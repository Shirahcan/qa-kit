# qa-kit

The shared test register for every Shirahcan product test round: units extracted from code down to atomic units, scenarios, claims, runs, evidence and coverage.

Spec: Portify `docs/superpowers/specs/2026-11-29-porter-test-register-design.md`.

## Testers, groups and phases (v0.6.0)

- Testers are kept in `qa_testers`, one group each: `developer` or `non_technical` (`TesterService`). The product decides who may be one.
- Every claim, run and coverage row belongs to a phase: `dev` (developer testing, every check) or `ux` (UI/UX testing, only the kinds in `qa-kit.ux_kinds`).
- UI/UX testing of a scenario is refused until the developers passed every check in it that a person sees (`Phases`).

## Behaviour checks (v0.8.0)

A check that says what a feature must DO, not only who may reach it: an atomic unit of kind `behaviour`
(`QaUnit::KIND_BEHAVIOUR`) with a `spec` (`start`, `where`, `do`, `expect`, optional `variant`) and `builds_on` (the
checks it extends). A product writes them through an ordinary `UnitExtractor` with `ExtractedUnit::specified()`.
The spec is part of the fingerprint, so changing what a check tests marks its old passes stale; an admin's spec
(`edited_fields` contains `spec`) survives every re-extract. `BuildsOnOrder::order()` runs checks after what they
build on and refuses a circle; `BuildsOnOrder::dependants()` is what a failure blocks. Migration
`2026_12_02_000000_add_behaviour_spec_to_qa_units` adds two nullable JSON columns, nothing else.

## BWL, the browser walk language, and walks (v0.9.0)

A behaviour check is run by a WALK: a BWL script, one step per line, on the server (`api`) or in the tester's own
browser tab (`tab`). ONE definition, `resources/bwl/verbs.json` (verbs, roles, server ops, expectations); everything
else reads it and nothing restates it.

| Class | What it does |
|---|---|
| `Bwl\BwlParser` | Reads a script into `BwlStep`s; a line it cannot read is a located `BwlProblem` (never an exception) |
| `Bwl\BwlAnalyzer` | What the script means: every `{name}` saved before it is read, server ops known and complete, tab-only steps noted on the api engine |
| `Bwl\BwlSpec` | The language as taught to the model that writes a walk, derived from verbs.json |
| `Models\QaWalkScript` | The script for one check's spec (its fingerprint) and engine: written once, replayed with no AI; `needs_review` after a repair; `retire()` when the script itself was wrong, so it is never replayed and `lastRetired()` tells the next write what to repair (v0.9.2) |
| `Models\QaWalk` | One run: cursor, status, saved values, who it acts as. `liveInTabFor()` is what a tab resumes on every page load; `record()` only accepts the step at the cursor (a stale tab cannot overwrite a later one) |
| `Models\QaWalkStep` | What one step did (passed, failed, not_checked, skipped) with its evidence |

A walk on the server that could not check its tab-only steps ends `partial`, never `passed`. Migration
`2026_12_03_000000_create_qa_walk_tables` creates three tables and changes nothing else; `2026_12_04` adds `engine` and
`2026_12_05` adds `retired_at` + `retired_because` to `qa_walk_scripts` (nullable, additive).

`save` keeps an id the product made (v0.9.2): `save request = "record:Model.field where k=v"` (the newest match) or
`save request = "response:data.id"` (the last call's answer). The host product evaluates both on the server. Since
v0.9.3 a save's value is the rest of the line, so the quotes are optional.
