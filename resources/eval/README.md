# Eval manifest: `clips.json`

Input for `php artisan analyses:eval-verdicts`. Lists the real, labeled clips
to run through `GeminiClient::analyze()` (3 times each) to measure latency
(p50/p95), accuracy against the expected label, and repeatability.

The actual video files are **not committed to the repo** — supply your own
10-15 clips locally and point this manifest at them before running the
command.

## Schema

A JSON array of objects:

```json
[
  {
    "path": "storage/eval-clips/clip-01.mp4",
    "expected_label": "foul"
  },
  {
    "path": "/absolute/path/to/clip-02.mp4",
    "expected_label": "no_foul"
  }
]
```

- `path` — absolute path, or a path relative to the repo root (resolved
  against `base_path()`). The file must exist when the command runs.
- `expected_label` — one of `"foul"` or `"no_foul"`. There is no
  `"cannot_assess"` label: pick clips where a human reviewer is confident of
  the correct verdict.

## Running

```
php artisan analyses:eval-verdicts
```

Or against a different manifest (e.g. a fixture in tests):

```
php artisan analyses:eval-verdicts --manifest=path/to/manifest.json
```

Results are written to
`context/changes/upload-clip-get-verdict/eval-results.md` and echoed to the
console.
