# Product and architecture source documents

The PDFs below are the project’s preserved reference inputs. They are stored unchanged; implementation work should consult them alongside the repository’s current code, tests, migrations, and deployment configuration.

| Document | Repository path | SHA-256 |
|---|---|---|
| Finance & Asset Platform Architecture Baseline | [`architecture/reference/finance_asset_platform_architecture_baseline.pdf`](architecture/reference/finance_asset_platform_architecture_baseline.pdf) | `8bfcfbbe1ccb1b8dd8c5716ef1b0756a53d18ed252309b738212c0bc11a9f47a` |
| Qidus Finance & Asset Management PRD v1 | [`product/reference/qidus_finance_asset_management_prd_v1.pdf`](product/reference/qidus_finance_asset_management_prd_v1.pdf) | `352c3f911d0f38333feb4e858dc67d2a29492ff92ab5606bb67a5f5eb41d9215` |

## How to use these sources

- Treat the approved PRD and architecture baseline as requirements and design constraints; do not silently override them to fit an implementation shortcut.
- Before changing behavior or architecture, trace the relevant requirement through the current implementation, tests, schema, and deployment setup. Record conflicts or ambiguities for owner review rather than guessing.
- Keep implementation analyses and decisions in their existing Markdown files (for example, `architecture/IDENTITY_AUTHORIZATION_REFERENCE_ANALYSIS.md` and `decisions/`). Link them to the source document and page/section when one can be identified.
- These PDFs are preserved as immutable source snapshots, not editable working documents. For an approved revision, add a new versioned source file, update this index and its checksum, and retain prior versions unless the owner explicitly directs otherwise.
- A PDF alone does not prove an implementation feature exists. Verify behavior against executable code and tests before describing it as implemented.
