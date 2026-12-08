# Changelog

All notable changes to `automotive-json-ld` will be documented in this file.

## 0.0.16 - 2026-12-08

- New optional config `car_types`: the car sections of the site (pagetype => breadcrumb
  name, URL slug, optional aliases and search results route). A site can add a section
  the package did not know, e.g. Peugeot's "Referenční vozy" (`democars`,
  `/referencni-vozy`), and its breadcrumbs no longer fall back to "Nové vozy".
- New optional config `item_conditions`: schema.org itemCondition per `car_state_id`.
  The default still maps demo cars (2) to `DemoCondition`, which is not a schema.org
  value; new sites should map 2 to `UsedCondition`.
- Without the new keys the generated JSON-LD is the same as in 0.0.15.

## 0.1.0 - 2025-06-25

Init version
