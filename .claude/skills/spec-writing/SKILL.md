---
name: spec-writing
description: Template and method for writing feature specs/PRDs and acceptance criteria for CRM features (items, lead, offer, order, agreement). Use when turning an idea into an implementable spec.
---

# Spec Writing

Inspect the repo first (models, migrations, routes, policies), then produce:

## Template
1. **Problem** — who is affected, what hurts, evidence.
2. **Goals / Non-goals**
3. **Users & roles** — sales, manager, finance, admin; permissions per action.
4. **User stories** — "As a <role> I want <action> so that <outcome>".
5. **Workflow impact** — entities, status changes, transition map, handoff data.
6. **Data model** — new/changed tables, columns, indexes, constraints, migration/backfill plan.
7. **UI/UX** — screens, fields, validation, empty/error states.
8. **Business rules** — pricing, discounts, tax, numbering, approvals.
9. **Acceptance criteria** — Given/When/Then, including edge and negative cases.
10. **Tests** — feature tests for transitions, policies, calculations.
11. **Metrics** — how success is measured.
12. **Risks & open questions** — with chosen defaults.
13. **Rollout** — phases, feature flags, rollback.

## Prioritization
Score by impact, confidence, effort (RICE-lite); slice into the smallest end-to-end increment first.

## Quality bar
Unambiguous, testable, covers permissions and data integrity, states what is out of scope.
