# Global Search (Amharic-Normalized)

**Status:** Implemented in Track D PR #27 (schema `v1.12.0`).  
**PRD / Architecture references:** PRD §7.1, §10.2, §14, AC-16, AC-19, AC-22, OD-17; Architecture Baseline §3.4 & §6.2.

## Overview

`app/Platform/Search/` provides a shared, permission-enforced, Amharic- and English-aware search service reused across the Asset, Inventory, Procurement, and Document modules (`/asset/search`, and ready for `/api/v1/search` in PR #30).

### Why a MariaDB-backed adapter first (cPanel safe, no `pdo_sqlite` required)

The default `MariaDbSearchEngine` (`App\Platform\Search\Infrastructure\MariaDbSearchEngine`) queries two InnoDB tables defined in `database/schema/search.sql`:

- `search_documents` — normalized projection of 12 entity types (`asset`, `location`, `category`, `custody`, `maintenance`, `inventory_item`, `inventory_movement`, `supplier`, `purchase_request`, `purchase_order`, `goods_receipt`, `document`).
- `search_index_state` — lightweight `(source_row_count, source_max_id, source_max_stamp)` watermarks per entity type so `SearchIndexer::syncIfStale()` refreshes only types whose source rows changed (including soft-deletes on `documents` and parent category/location renames).

This avoids requiring Redis, Elasticsearch, or `pdo_sqlite` on shared cPanel hosting (AC-22), and avoids InnoDB `FULLTEXT`'s default 3-character minimum token limit so 1- and 2-character Ethiopic words (`ሰው`, `ሠው`, `ዕቃ`, `እቃ`, `ሥራ`) and short codes (`IT`, `HP`, `A4`) remain searchable.

### Open Decision OD-17 (`teamtnt/tntsearch` & SSMS tokenizer)

Both the text normalizer (`TextNormalizerInterface`) and the query backend (`SearchEngineInterface`) sit behind clean contracts. `AmharicNormalizer` implements standard idempotent, 1-to-1 Ethiopic homophone folding:

- **ሀ-series:** `ሐ`, `ኀ`, `ኸ` → `ሀ` (all 7 orders), plus 4th-order `ሃ`, `ሓ`, `ኃ`, `ኻ` → `ሀ`
- **Labialized ሀ:** `ሗ`, `ዃ` → `ኋ`; `ዀ`, `ዂ`, `ዄ`, `ዅ` → `ኈ`, `ኊ`, `ኌ`, `ኍ`
- **ሰ-series:** `ሠ` → `ሰ` (all 7 orders) and `ሧ` → `ሷ`
- **አ-series:** `ዐ` → `አ` (all 7 orders), plus 4th-order `ኣ`, `ዓ` and `ኧ` → `አ`
- **ጸ-series:** `ፀ` → `ጸ` (all 7 orders) and `ፇ` → `ጿ`
- Strips Ethiopic combining gemination/vowel marks (`U+135D..U+135F`) and zero-width characters; folds Ethiopic punctuation (`፠ ፡ ። ፣ ፤ ፥ ፦ ፧ ፨`) and ASCII punctuation to spaces; strips `QIDUS:<TYPE>:` QR payload envelopes with a ranking boost for the scanned entity type.

Once the exact SSMS TNTSearch tokenizer source and license are verified and target-host `pdo_sqlite` availability is confirmed (`OD-17`, `OD-03`), either reconcile `AmharicNormalizer::HOMOPHONE_MAP` against SSMS or register a `TntSearchEngine` implementing `SearchEngineInterface` with zero changes to controllers, views, or API callers.

## Security & Authorization (AC-19)

- `/asset/search` calls `AssetWorkspaceContext::requireBusinessUser()` (blocking unauthenticated users and `super_admin` / technical accounts with `403`).
- Users holding zero searchable `*:view` permissions receive `403`.
- No new Casbin permissions were added; visibility is derived strictly from each caller's existing entity `*:view` policies.
- **Double-layer enforcement:** `MariaDbSearchEngine` pre-filters both hit rows **and** facet counts by authorized `(entity_type, permission_resource, permission_action)` — and for polymorphic `document` rows, also enforces `DocumentCatalog::ENTITY_TYPES[$type]['view']` via `secondary_resource`/`secondary_action` so a user with `documents:files:view` cannot discover a document attached to a record they cannot view (e.g. a Purchase Order). Every returned row is post-filtered against `$allows()` before leaving the engine.
- `SearchHighlighter` maps normalized codepoint spans back to original characters and HTML-escapes every slice before wrapping matches in `<mark>`.
- Every returned URL passes `SearchCatalog::safeUrlPath()` (strictly `/asset/...`).
- Soft-deleted documents (`deleted_at IS NOT NULL`) are excluded from both indexing and watermarks.

## Operations & CLI

```bash
php bin/search-reindex.php                # Full rebuild of all 12 entity types
php bin/search-reindex.php --if-stale     # Refresh only changed entity types
php bin/search-reindex.php --type=asset   # Rebuild a single entity type
php bin/search-reindex.php --json         # JSON summary (Cron / monitoring)
```
