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
