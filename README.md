# qa-kit

The shared test register for every Shirahcan product test round: units extracted from code down to atomic units, scenarios, claims, runs, evidence and coverage.

Spec: Portify `docs/superpowers/specs/2026-11-29-porter-test-register-design.md`.

## Testers, groups and phases (v0.6.0)

- Testers are kept in `qa_testers`, one group each: `developer` or `non_technical` (`TesterService`). The product decides who may be one.
- Every claim, run and coverage row belongs to a phase: `dev` (developer testing, every check) or `ux` (UI/UX testing, only the kinds in `qa-kit.ux_kinds`).
- UI/UX testing of a scenario is refused until the developers passed every check in it that a person sees (`Phases`).
