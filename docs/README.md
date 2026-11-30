# Clinic application: documentation

| Document | What it is |
| --- | --- |
| [Project flow (complete)](PROJECT-FLOW.md) | One document describing how the whole application works, one workflow at a time: who does what, in which order, the rules enforced, what is recorded. Start here. |
| [Specialty modules: vision and plan](specialty-modules-vision-and-plan.md) | Plan for the specialty modules (general medicine, eye, paediatrics and so on) and the shared foundation already built. |
| [Organization-wide patient identity: future architecture](patient-identity-future-architecture.md) | Design only, not built: recognizing one patient across the branches of a clinic. |

## Notes for maintainers

- The documents describe what is built and running. Plans and designs say so at the top.
- Several code comments point to documents that are **not in this repository**: `docs/CONTRACTS.md`, `docs/transformation/PLAN.md`, `docs/phase-6-expenses.md`, `docs/phase-8-payroll.md`. The behaviour they describe is summarized in `PROJECT-FLOW.md` (surface separation in [13](PROJECT-FLOW.md#13-rules-that-apply-everywhere), specialties in [03](PROJECT-FLOW.md#3-setting-up-a-clinic), expenses and payroll in [11](PROJECT-FLOW.md#11-back-office)). If the originals exist elsewhere, add them here.
- Diagrams use [Mermaid](https://mermaid.js.org/), which GitHub, GitLab and VS Code (Markdown preview) render.
