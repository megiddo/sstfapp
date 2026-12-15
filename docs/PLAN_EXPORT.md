# Exercise plan exporter — plan, design, checklist (v0.1.10)

## Plan

Add a per-schedule exercise plan exporter to SSTF. The existing
`GET /api/export` downloads the whole per-user SQLite file (account, logs,
everything) — that is a backup, not a shareable plan. The new exporter emits
one schedule ("plan"): its sets in week order and each set's exercises in
order, with no account data, no logs, and no credentials.

Formats, one endpoint, chosen by query param:

- `json` (default) — versioned, pretty-printed, machine-readable; the format a
  future importer would consume.
- `csv` — one row per exercise (a set with no exercises still gets one row),
  for spreadsheets.
- `markdown` — human-readable week plan, for pasting/sharing.

## Design

### API

`GET /api/schedules/{id}/export?format=json|csv|markdown`

- Session required (existing `SessionAuth` middleware covers `/api/*`).
- `{id}` must be a positive integer naming a live (non-archived) schedule owned
  by the caller; otherwise `404 { error: { code: "not_found", ... } }`, matching
  the other schedule routes. Another user's schedule id is simply not in the
  caller's file, so it 404s the same way.
- Unknown `format` → `400 invalid_request`. Missing `format` → `json`.
- Success → file download via the existing `FileResponder`:
  - filename `sstf-plan-{slug}.{json|csv|md}` where slug is the schedule name
    lowercased, non-alphanumerics collapsed to `-`, trimmed, length-capped,
    falling back to `schedule` when nothing usable remains. No email, no ids.
  - content types `application/json`, `text/csv; charset=utf-8`,
    `text/markdown; charset=utf-8`.

### Export contents

Ordering is the repository order: sets by `day_of_week, start_minutes,
sort_order, id`; exercises by `sort_order, id`. Internal row ids (schedule,
set, set_exercise) are omitted; `global_exercise_id` is kept so a future
importer can re-link to the catalog.

JSON shape:

```json
{
  "format": "sstf-exercise-plan",
  "version": 1,
  "exported_at": "2026-12-15T13:21:02+00:00",
  "schedule": { "name": "Hypertrophy", "is_active": true },
  "sets": [
    {
      "name": "Evening",
      "day_of_week": 3,
      "day": "Wednesday",
      "start_minutes": 1080,
      "start_time": "18:00",
      "sort_order": 0,
      "exercises": [
        {
          "name": "Bench Press",
          "muscle_group": "Chest",
          "equipment": "Barbell",
          "global_exercise_id": 1,
          "sort_order": 0
        }
      ]
    }
  ]
}
```

CSV columns: `schedule,day,day_of_week,start_time,start_minutes,set,
set_sort_order,exercise_order,exercise,muscle_group,equipment,
global_exercise_id`. `exercise_order` is 1-based position in the set; empty
for a set with no exercises. Proper CSV quoting (commas/quotes/newlines in
names) via `fputcsv`.

Markdown: `# {schedule}` title, one `## {Day}` section per day that has sets,
`### {set} · {h:mm AM/PM}` per set, numbered exercises with
` — {muscle_group} · {equipment}` appended when present, `_No exercises._`
for an empty set, `_No sets yet._` for an empty schedule.

### Code layout (existing conventions)

- `backend/src/Domain/PlanExportFormat.php` — backed enum (`json`, `csv`,
  `markdown`) with extension + content type; `tryFrom` handles validation.
- `backend/src/Domain/ExportedPlan.php` — readonly value object
  (`bytes`, `filename`, `contentType`).
- `backend/src/Domain/ExercisePlanExporter.php` — pure serializer:
  `export(Schedule, list<TrainingSet>, PlanExportFormat, DateTimeImmutable)`.
  No I/O, no PDO; unit-testable and mutation-friendly.
- `backend/src/Services/PlanExportService.php` — loads the live schedule
  (`ScheduleRepository::getLive`) and its sets
  (`SetRepository::listForSchedule`), stamps `ClockInterface::now()`, delegates
  to the exporter. Throws `ScheduleNotFoundException` through.
- `ExportController::plan()` — thin: auth attribute, positive id, format
  parsing, error envelope, `FileResponder::download`. Route + DI wiring in
  `backend/config/`.
- Frontend: `downloadPlanExport(scheduleId, format)` in
  `frontend/src/lib/export.ts` beside `downloadExport`, reusing the
  content-disposition parser and error mapping. `ExportPlanSheet.svelte`
  (bottom sheet like `ConfirmSheet`) offers JSON / CSV / Markdown / Cancel.
  `ScheduleListPage` gains an **Export** action per card that opens the sheet
  and downloads via the existing `triggerBrowserDownload`; failures surface in
  the page error line. Injectable props follow the page's existing pattern.
- Version bump to `0.1.10` (`frontend/package.json`, `package-lock.json`,
  `version.ts`, version assertions in tests), as in prior ship commits.
- Docs: DESIGN.md API table + export section, UI.md copy, README backup/export
  section, MILESTONES.md phase entry.

### Non-goals

- No importer (the JSON `format`/`version` fields reserve that path).
- No change to the SQLite whole-account export.
- No logs, weights, or history in the plan export.
- Archived schedules stay unexportable, like every other schedule route.

## Milestone checklist

- [ ] M1 Backend: format enum, value object, pure exporter + unit tests
      (all three formats, empty schedule/set, quoting/escaping, slug rules).
- [ ] M2 API: service, controller action, route, DI + integration tests
      (auth, 404s, bad format, headers, per-user isolation, no account data).
- [ ] M3 Frontend: `downloadPlanExport`, export sheet, schedule-card action +
      unit/component tests (success per format, failure surfaces, cancel).
- [ ] M4 Docs + version bump to 0.1.10.
- [ ] M5 Hygiene gates in Docker on hal9k, all locked thresholds:
      PHPUnit green, PHP coverage ≥ 95%, Infection MSI ≥ 80%;
      Vitest green, Svelte coverage ≥ 95%, Stryker ≥ 70%.
- [ ] M6 Dispatcher independently re-runs gates, FF-only merge to `main`,
      deploy to prod (`/var/www/singleset`, preserving its local
      compose port-binding change), verify live version + endpoint auth.

Dev happens in the scratch checkout `~/sstfapp-plan-export` on hal9k with its
own `.env` (from `.env.example`), its own `data/`, compose project
`sstf-plan-export`, and non-prod ports (`API_PORT=27280`, `WEB_PORT=5183`).
Prod data is never touched by dev or tests.
