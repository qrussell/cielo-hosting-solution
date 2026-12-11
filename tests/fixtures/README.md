# Test fixtures

- `skyhs-1.0.8/`: files from stock SkyHS Hosting Solution 1.0.8 (GPL-2.0-or-later,
  imported on the `skyhs-upstream` branch as commit 4eeb11d), unchanged. Only the
  files the Cielo patcher edits and the files that hold the SkyHS classes,
  methods, hooks and meta keys Cielo relies on are kept.
- `skyhs-1.0.8-cielo/`: the same four patched files from the patched build on
  `skyhs-upstream` (ffafcc2, release skyhs-1.0.8-cielo.1). The patcher's result
  must match them, apart from the build's `Update URI` header.

When a new SkyHS release is supported, add a `skyhs-<version>/` folder the same
way and run the tests with `SKYHS_DIR=tests/fixtures/skyhs-<version> composer test`,
or point `SKYHS_DIR` at a full unzipped copy of that release.
