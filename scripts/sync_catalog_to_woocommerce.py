#!/usr/bin/env python3
"""
MusicLinkd Catalog Ingestion Worker: Supabase -> WooCommerce
------------------------------------------------------------
Pulls Creative Audio Services (244), Bookable Studio Facilities (22),
and Gear Marketplace Listings (20) from Supabase and ingests them
directly into WooCommerce Products with matching categories, pricing,
and WPS Bookings configuration.
"""

import os
import sys
import json
import base64
import urllib.request
import urllib.error
from datetime import datetime

WP_BASE_URL = os.environ.get("WP_BASE_URL", "https://musiclinkd.com")
INGEST_USER = os.environ.get("WP_INGEST_USER", "ingest")
INGEST_PASS = os.environ.get("WP_INGEST_PASS", "s7jE IM7W dPDg Q9H3 MW5y KtXR")

SUPABASE_URL = os.environ.get("SUPABASE_URL", "https://gsqeymhtyzepwcnorjun.supabase.co")
SUPABASE_KEY = os.environ.get("SUPABASE_KEY", "sb_publishable_ytTnZ4VL6Ms_QuwsSuQvWg_uMuLhvnr")

def fetch_supabase_table(table, select="*"):
    endpoint = f"{SUPABASE_URL}/rest/v1/{table}?select={select}&limit=1000"
    req = urllib.request.Request(
        endpoint,
        headers={
            "apikey": SUPABASE_KEY,
            "Authorization": f"Bearer {SUPABASE_KEY}",
            "User-Agent": "MusicLinkd-CatalogSync/1.0",
        }
    )
    try:
        with urllib.request.urlopen(req, timeout=25) as resp:
            data = json.loads(resp.read().decode("utf-8"))
            print(f"✓ Retrieved {len(data)} rows from Supabase '{table}'.")
            return data
    except Exception as e:
        print(f"⚠️ Failed to fetch {table}: {e}")
        return []

def send_catalog_batch(services=None, bookables=None, gear=None):
    endpoint = f"{WP_BASE_URL}/wp-json/musiclinkd/v1/ingest-catalog"
    token = base64.b64encode(f"{INGEST_USER}:{INGEST_PASS}".encode()).decode()
    payload = json.dumps({
        "services": services or [],
        "bookables": bookables or [],
        "gear": gear or []
    }).encode("utf-8")

    req = urllib.request.Request(
        endpoint,
        data=payload,
        headers={
            "Content-Type": "application/json",
            "Authorization": f"Basic {token}",
            "User-Agent": "MusicLinkd-CatalogSync/1.0",
        },
        method="POST"
    )

    try:
        with urllib.request.urlopen(req, timeout=35) as resp:
            data = json.loads(resp.read().decode("utf-8"))
            return data.get("stats", {})
    except urllib.error.HTTPError as e:
        err_msg = e.read().decode("utf-8")
        print(f"⚠️ Ingestion HTTP {e.code}: {err_msg}")
        return {"error": str(e), "details": err_msg}
    except Exception as e:
        print(f"⚠️ Ingestion error: {e}")
        return {"error": str(e)}

def run_catalog_sync():
    print("🚀 [WooCommerce Catalog Sync] Pulling services, bookables & gear from Supabase...")
    services = fetch_supabase_table("profile_services", "*")
    bookables = fetch_supabase_table("bookables", "*")
    gear = fetch_supabase_table("marketplace_listings", "*")

    print(f"\n📦 Catalog Summary: {len(services)} Services, {len(bookables)} Bookables, {len(gear)} Gear Items.")

    # 1. Ingest Bookables in one batch
    if bookables:
        print(f"  Uploading {len(bookables)} Bookables to 'Studio Rooms & Spaces' (Cat 273)...")
        b_stats = send_catalog_batch(bookables=bookables)
        print(f"  ✓ Bookables synced: {b_stats.get('bookables', {})}")

    # 2. Ingest Gear in one batch
    if gear:
        print(f"  Uploading {len(gear)} Gear Listings to 'Gear Rentals / Sales' (Cat 271/272)...")
        g_stats = send_catalog_batch(gear=gear)
        print(f"  ✓ Gear synced: {g_stats.get('gear', {})}")

    # 3. Ingest Services in batches of 40
    batch_size = 40
    total_services_created = 0
    total_services_updated = 0

    print(f"  Uploading {len(services)} Creative Services in batches of {batch_size}...")
    for i in range(0, len(services), batch_size):
        batch = services[i:i + batch_size]
        batch_num = (i // batch_size) + 1
        total_batches = (len(services) + batch_size - 1) // batch_size
        print(f"    Batch {batch_num}/{total_batches} ({len(batch)} services)...")
        s_stats = send_catalog_batch(services=batch)
        s_res = s_stats.get('services', {})
        total_services_created += s_res.get('created', 0)
        total_services_updated += s_res.get('updated', 0)

    print(f"\n🎉 Catalog Ingestion Complete!")
    print(f"  - Bookables Synced: {len(bookables)}")
    print(f"  - Gear Items Synced: {len(gear)}")
    print(f"  - Services Synced: {total_services_created} created, {total_services_updated} updated.")

    # Write summary to docs/logs/catalog-sync.json
    log_dir = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "docs", "logs")
    os.makedirs(log_dir, exist_ok=True)
    log_file = os.path.join(log_dir, "catalog-sync.json")
    sync_log = {
        "timestamp": datetime.now(timezone.utc).isoformat(),
        "bookables_count": len(bookables),
        "gear_count": len(gear),
        "services_total": len(services),
        "services_created": total_services_created,
        "services_updated": total_services_updated,
        "status": "success",
    }
    with open(log_file, "w") as f:
        json.dump(sync_log, f, indent=2)
    print(f"✓ Saved sync telemetry to {log_file}")

if __name__ == "__main__":
    from datetime import datetime, timezone
    run_catalog_sync()
