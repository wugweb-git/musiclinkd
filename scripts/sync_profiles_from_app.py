#!/usr/bin/env python3
"""
MusicLinkd App Profile Ingestion Worker
---------------------------------------
Pulls all verified profiles (Talent & Businesses) from musiclinkd-app
(Supabase `profiles` table) and ingests them into the WordPress Custom Post Type
(`profile`) with full SCF (Secure Custom Fields) and taxonomy mapping, plus
synchronization into FluentCRM.
"""

import os
import sys
import json
import base64
import urllib.request
import urllib.error
from datetime import datetime, timezone

WP_BASE_URL = os.environ.get("WP_BASE_URL", "https://musiclinkd.com")
INGEST_USER = os.environ.get("WP_INGEST_USER", "ingest")
INGEST_PASS = os.environ.get("WP_INGEST_PASS", "s7jE IM7W dPDg Q9H3 MW5y KtXR")

SUPABASE_URL = os.environ.get("SUPABASE_URL", "https://gsqeymhtyzepwcnorjun.supabase.co")
SUPABASE_KEY = os.environ.get("SUPABASE_KEY", "sb_publishable_ytTnZ4VL6Ms_QuwsSuQvWg_uMuLhvnr")

def fetch_supabase_profiles():
    """Fetches all profiles from Supabase REST API."""
    endpoint = f"{SUPABASE_URL}/rest/v1/profiles?select=*"
    print(f"📥 Querying Supabase profiles from {SUPABASE_URL}...")
    req = urllib.request.Request(
        endpoint,
        headers={
            "apikey": SUPABASE_KEY,
            "Authorization": f"Bearer {SUPABASE_KEY}",
            "User-Agent": "MusicLinkd-ProfileSync/1.0",
        }
    )
    try:
        with urllib.request.urlopen(req, timeout=15) as resp:
            profiles = json.loads(resp.read().decode("utf-8"))
            print(f"✓ Retrieved {len(profiles)} profiles from Supabase.")
            return profiles
    except Exception as e:
        print(f"❌ Failed to fetch Supabase profiles: {e}")
        return []

def fetch_supabase_table(table, select="*"):
    """Fetches records from a Supabase table."""
    endpoint = f"{SUPABASE_URL}/rest/v1/{table}?select={select}&limit=1000"
    req = urllib.request.Request(
        endpoint,
        headers={
            "apikey": SUPABASE_KEY,
            "Authorization": f"Bearer {SUPABASE_KEY}",
            "User-Agent": "MusicLinkd-ProfileSync/1.0",
        }
    )
    try:
        with urllib.request.urlopen(req, timeout=20) as resp:
            data = json.loads(resp.read().decode("utf-8"))
            print(f"✓ Retrieved {len(data)} rows from {table}.")
            return data
    except Exception as e:
        print(f"⚠️ Failed to fetch {table}: {e}")
        return []

def send_batch_to_wordpress(batch):
    """Sends a batch of profiles to WordPress REST ingestion endpoint."""
    endpoint = f"{WP_BASE_URL}/wp-json/musiclinkd/v1/ingest-profiles"
    token = base64.b64encode(f"{INGEST_USER}:{INGEST_PASS}".encode()).decode()
    payload = json.dumps({"profiles": batch}).encode("utf-8")

    req = urllib.request.Request(
        endpoint,
        data=payload,
        headers={
            "Content-Type": "application/json",
            "Authorization": f"Basic {token}",
            "User-Agent": "MusicLinkd-ProfileSync/1.0",
        },
        method="POST"
    )

    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            data = json.loads(resp.read().decode("utf-8"))
            return data.get("stats", {})
    except urllib.error.HTTPError as e:
        err_msg = e.read().decode("utf-8")
        print(f"⚠️ WordPress HTTP {e.code}: {err_msg}")
        return {"error": str(e), "details": err_msg}
    except Exception as e:
        print(f"⚠️ Ingestion error: {e}")
        return {"error": str(e)}

def fetch_supabase_taxonomies():
    """Fetches master taxonomy_options (person_types, genres, cities, instruments, amenities, equipment, pricing/listing types) from Supabase."""
    endpoint = f"{SUPABASE_URL}/rest/v1/taxonomy_options?category_key=in.(person_types,genres,cities,instruments,amenities,equipment_categories,pricing_models,business_services)&select=category_key,slug,label&limit=1000"
    req = urllib.request.Request(
        endpoint,
        headers={
            "apikey": SUPABASE_KEY,
            "Authorization": f"Bearer {SUPABASE_KEY}",
            "User-Agent": "MusicLinkd-ProfileSync/1.0",
        }
    )
    try:
        with urllib.request.urlopen(req, timeout=15) as resp:
            options = json.loads(resp.read().decode("utf-8"))
            print(f"✓ Retrieved {len(options)} master taxonomy options from Supabase.")
            return options
    except Exception as e:
        print(f"⚠️ Failed to fetch master taxonomies: {e}")
        return []

def sync_master_taxonomies():
    """Seeds all master taxonomy terms into WordPress."""
    options = fetch_supabase_taxonomies()
    if not options:
        return
    endpoint = f"{WP_BASE_URL}/wp-json/musiclinkd/v1/ingest-taxonomies"
    token = base64.b64encode(f"{INGEST_USER}:{INGEST_PASS}".encode()).decode()
    payload = json.dumps({"options": options}).encode("utf-8")
    req = urllib.request.Request(
        endpoint,
        data=payload,
        headers={
            "Content-Type": "application/json",
            "Authorization": f"Basic {token}",
            "User-Agent": "MusicLinkd-ProfileSync/1.0",
        },
        method="POST"
    )
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            res = json.loads(resp.read().decode("utf-8"))
            print(f"✓ Master Taxonomies synced: +{res.get('created', 0)} created, {res.get('existing', 0)} existing.")
    except Exception as e:
        print(f"⚠️ Master taxonomy sync error: {e}")

def run_profile_sync():
    print("🚀 [Profile Ingestion Worker] Starting Supabase -> WordPress SCF sync...")
    start_time = datetime.now()
    sync_master_taxonomies()
    profiles = fetch_supabase_profiles()

    if not profiles:
        print("⚠️ No profiles found or failed to fetch. Aborting.")
        sys.exit(1)

    print("📥 Querying rich profile relations (portfolio, services, bookables, equipment, business profiles, collabs, bands, reviews)...")
    portfolio_items = fetch_supabase_table("portfolio_items", "id,user_id,title,kind,description,role,collaborators,cover_url,media_url,release_year,duration,featured,published")
    services = fetch_supabase_table("profile_services", "id,profile_id,name,description,price_paise,price_unit,turnaround,work_modes,deliverables,pricing_model,min_hours")
    bookables = fetch_supabase_table("bookables", "id,owner_profile_id,name,hourly_rate_paise,amenities,operating_hours,cancellation_policy")
    equipment = fetch_supabase_table("bookable_equipment", "id,bookable_id,name,category,quantity,included")
    businesses = fetch_supabase_table("profile_business", "*")

    collabs = fetch_supabase_table("collabs", "id,slug,name,genres,city,type,cover_url,avatar_url")
    collab_members = fetch_supabase_table("collab_members", "collab_id,profile_id,role,instrument,since_year")

    bands = fetch_supabase_table("bands", "id,slug,name,genres,city,avatar_url")
    band_members = fetch_supabase_table("band_members", "band_id,profile_id,role,instrument,since_year")

    reviews = fetch_supabase_table("reviews", "id,target_profile_id,author_name,context,rating,body,created_at")

    biz_by_prof = {b["profile_id"]: b for b in businesses if b.get("profile_id")}

    # Group by profile
    port_by_user = {}
    for p in portfolio_items:
        uid = p.get("user_id")
        if uid:
            port_by_user.setdefault(uid, []).append(p)

    serv_by_prof = {}
    for s in services:
        pid = s.get("profile_id")
        if pid:
            serv_by_prof.setdefault(pid, []).append(s)

    book_by_owner = {}
    for b in bookables:
        oid = b.get("owner_profile_id")
        if oid:
            book_by_owner.setdefault(oid, []).append(b)

    eq_by_book = {}
    for e in equipment:
        bid = e.get("bookable_id")
        if bid:
            eq_by_book.setdefault(bid, []).append(e)

    # Group collabs by profile
    collab_dict = {c["id"]: c for c in collabs if c.get("id")}
    collabs_by_prof = {}
    for m in collab_members:
        pid = m.get("profile_id")
        cid = m.get("collab_id")
        if pid and cid in collab_dict:
            c_info = dict(collab_dict[cid])
            c_info["member_role"] = m.get("role")
            c_info["member_instrument"] = m.get("instrument")
            c_info["since_year"] = m.get("since_year")
            collabs_by_prof.setdefault(pid, []).append(c_info)

    # Group bands by profile
    band_dict = {b["id"]: b for b in bands if b.get("id")}
    bands_by_prof = {}
    for m in band_members:
        pid = m.get("profile_id")
        bid = m.get("band_id")
        if pid and bid in band_dict:
            b_info = dict(band_dict[bid])
            b_info["member_role"] = m.get("role")
            b_info["member_instrument"] = m.get("instrument")
            b_info["since_year"] = m.get("since_year")
            bands_by_prof.setdefault(pid, []).append(b_info)

    # Group reviews by target profile
    reviews_by_prof = {}
    for r in reviews:
        tid = r.get("target_profile_id")
        if tid:
            reviews_by_prof.setdefault(tid, []).append(r)

    # Attach to each profile
    for p in profiles:
        pid = p["id"]
        p["portfolio"] = port_by_user.get(pid, [])
        p["services"] = serv_by_prof.get(pid, [])
        p["collabs"] = collabs_by_prof.get(pid, [])
        p["bands"] = bands_by_prof.get(pid, [])
        p["reviews"] = reviews_by_prof.get(pid, [])

        user_bookables = book_by_owner.get(pid, [])
        p["bookables"] = user_bookables
        user_eq = []
        for b in user_bookables:
            user_eq.extend(eq_by_book.get(b["id"], []))
        p["equipment"] = user_eq

        biz = biz_by_prof.get(pid)
        if biz:
            p["business"] = biz
            p["maps_url"] = biz.get("maps_url")
            p["business_address"] = biz.get("business_address")
            p["operating_hours"] = biz.get("operating_hours")
            p["capacity"] = biz.get("capacity")
            p["founded_year"] = biz.get("founded_year")
            p["legal_name"] = biz.get("legal_name")
            p["amenities"] = biz.get("amenities", [])
            p["equipment_list"] = biz.get("equipment_list", [])
            p["venue_features"] = biz.get("venue_features", [])
            p["policies"] = biz.get("policies", [])
            p["user_flow"] = "business_user"

        # Aggregate all amenities (business amenities + bookable room amenities + service amenity_slugs)
        all_amenities = []
        if p.get("amenities"):
            all_amenities.extend(p["amenities"] if isinstance(p["amenities"], list) else [])
        for b in user_bookables:
            if b.get("amenities") and isinstance(b["amenities"], list):
                all_amenities.extend(b["amenities"])
        for s in p.get("services", []):
            if s.get("amenity_slugs") and isinstance(s["amenity_slugs"], list):
                all_amenities.extend(s["amenity_slugs"])
        p["amenities"] = list(dict.fromkeys([str(a).strip() for a in all_amenities if a]))

        # Aggregate Booking Policies & Terms
        canc = ""
        for b in user_bookables:
            if b.get("cancellation_policy"):
                canc = b["cancellation_policy"]
                break
        if not canc and biz and biz.get("policies"):
            if isinstance(biz["policies"], list):
                canc = ", ".join([str(pol) for pol in biz["policies"] if pol])
            else:
                canc = str(biz["policies"])
        p["cancellation_policy"] = canc

        notice = 0
        for b in user_bookables:
            if b.get("notice_hours"):
                try:
                    notice = max(notice, int(b["notice_hours"]))
                except Exception:
                    pass
        for s in p.get("services", []):
            if s.get("notice"):
                try:
                    notice = max(notice, int(str(s["notice"]).replace("h", "").strip()))
                except Exception:
                    pass
        p["notice_hours"] = notice

        min_hrs = 0
        for s in p.get("services", []):
            if s.get("min_hours"):
                try:
                    min_hrs = max(min_hrs, int(s["min_hours"]))
                except Exception:
                    pass
        p["min_session_hours"] = min_hrs

    print(f"✓ Enriched {len(profiles)} profiles with portfolio ({len(portfolio_items)} works), services ({len(services)} services), collabs ({len(collabs)} collabs / {len(bands)} bands), reviews ({len(reviews)} reviews) & business details ({len(biz_by_prof)} studios/venues).")

    batch_size = 25
    totals = {
        "total": len(profiles),
        "created": 0,
        "updated": 0,
        "fluentcrm_synced": 0,
        "errors": [],
    }

    print(f"📦 Ingesting {len(profiles)} profiles in batches of {batch_size}...")

    for i in range(0, len(profiles), batch_size):
        batch = profiles[i:i + batch_size]
        batch_num = (i // batch_size) + 1
        total_batches = (len(profiles) + batch_size - 1) // batch_size
        print(f"  Uploading batch {batch_num}/{total_batches} ({len(batch)} profiles)...")

        stats = send_batch_to_wordpress(batch)
        if "error" not in stats:
            totals["created"] += stats.get("created", 0)
            totals["updated"] += stats.get("updated", 0)
            totals["fluentcrm_synced"] += stats.get("fluentcrm_synced", 0)
            if stats.get("errors"):
                totals["errors"].extend(stats.get("errors"))
            print(f"    ✓ Batch {batch_num} done: +{stats.get('created', 0)} created, ~{stats.get('updated', 0)} updated.")
        else:
            print(f"    ✗ Batch {batch_num} failed: {stats.get('error')}")

    elapsed = (datetime.now() - start_time).total_seconds()
    print("\n🎉 Profile Ingestion Complete!")
    print(f"⏱️ Time taken: {elapsed:.1f}s")
    print(f"📊 Summary:")
    print(f"   - Total Profiles Processed: {totals['total']}")
    print(f"   - New Profile Posts Created: {totals['created']}")
    print(f"   - Existing Posts Updated:   {totals['updated']}")
    print(f"   - FluentCRM Contacts Synced: {totals['fluentcrm_synced']}")
    if totals["errors"]:
        print(f"   - Errors encountered:       {len(totals['errors'])}")

    log_dir = os.path.join(os.path.dirname(os.path.dirname(__file__)), "docs", "logs")
    os.makedirs(log_dir, exist_ok=True)
    log_file = os.path.join(log_dir, "profiles-sync.json")

    log_data = {
        "timestamp": datetime.now(timezone.utc).isoformat(),
        "elapsed_seconds": round(elapsed, 2),
        "target_url": WP_BASE_URL,
        "supabase_project": SUPABASE_URL,
        "stats": totals,
    }

    with open(log_file, "w", encoding="utf-8") as f:
        json.dump(log_data, f, indent=2)
    print(f"📄 Telemetry log saved to {log_file}")

if __name__ == "__main__":
    run_profile_sync()
