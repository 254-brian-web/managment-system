# Python Architecture Report

**Project:** Unity SACCO Laravel application
**Investigation:** Read-only repository discovery
**Scope:** Python artifacts, Laravel integration, documentation, tests, and available Git history

## Findings

The repository contains one Python workflow: a small, deterministic member-data format checker. It is not a standalone web service, API, scheduled job, report exporter, or database client. Laravel invokes it as a child process while rendering the authorized Member Intelligence page. Laravel remains responsible for database access, authorization, duplicate and completeness analysis, HTTP responses, and CSV export.

The README’s current Phase 9 is the Member Intelligence CSV report. Python is documented as an additional local format check on that page. The source, tests, and commit that introduced the code agree with that design. The repository does not contain a separate original Python specification or external developer requirements, so any broader intended purpose cannot be established from repository evidence.

## Files and entry points

- `python/member_quality.py` — Python implementation; `main()` is the standard-input/standard-output command-line entry point.
- `python/__init__.py` — package marker.
- `python/tests/test_member_quality.py` — Python unit tests for analysis, limits, safe output, and CLI behavior.
- `app/Services/MemberQualityAnalysisService.php` — Laravel-side input construction, process invocation, output validation, and graceful failure handling.
- `app/Http/Controllers/MemberIntelligenceController.php` — calls the quality service for the page; the CSV export method does not call Python.
- `config/services.php` — interpreter configuration (`MEMBER_QUALITY_PYTHON`, defaulting to `python` on Windows and `python3` elsewhere).
- `routes/web.php` and `app/Policies/MemberPolicy.php` — route and role authorization context.
- `resources/views/members/intelligence.blade.php` — displays Python format findings or the unavailable state.
- `tests/Feature/MemberIntelligenceAnalysisTest.php` — Laravel integration tests built around a faked process.
- `README.md` — documents Phase 9 and the Python contract and setup.

Discovery found no notebooks, other Python scripts/packages, Python dependency manifests, or project-owned virtual environments outside excluded generated/dependency areas. The implementation imports only Python standard-library modules (`json`, `re`, `sys`, and `typing`); it declares Python 3.10 or newer in the README. Python is installed separately and is not installed by Composer or the frontend package manager.

## Workflow and data movement

1. An authenticated administrator or staff member requests `GET /members/intelligence`. The route is inside the `auth` and `role:admin,staff` middleware group, and the controller additionally authorizes `viewIntelligence`.
2. Laravel’s `MemberQualityAnalysisService` queries at most 5,001 members, selecting only `id`, `national_id`, and `phone`. More than 5,000 records causes a safe unavailable result without starting Python.
3. For an eligible dataset, Laravel serializes a version-1 JSON object containing a numeric record reference and the national ID and phone for each selected record. It enforces a 1 MiB input limit.
4. Laravel Process starts the configured interpreter with `-I -S` and the fixed `python/member_quality.py` path. It passes JSON through standard input, uses the project root as working directory, applies a five-second timeout, and gives the subprocess a reduced environment retaining only the interpreter search path and required OS variables.
5. Python validates the protocol and limits (1 MiB, 5,000 records, 20 characters per field), then checks nonblank national IDs against 7–8 ASCII digits and phones against `(?:\+254|0)[17][0-9]{8}`. Missing or whitespace-only fields are left to Laravel’s existing incomplete-record analysis.
6. Python writes compact JSON to standard output. The summary has record/finding counts; each finding contains only the record reference, field name, and stable error code. Input values are not copied to findings. Invalid input produces a fixed safe error code and nonzero exit status.
7. Laravel rejects nonzero exits, timeouts, oversized or invalid JSON, and results that fail strict schema, count, reference, field, or code validation. It logs a reason and, where applicable, exception type, then returns a generic unavailable message. Existing Laravel intelligence findings remain available.
8. The Blade view renders the validated format findings. `GET /members/intelligence/export` separately uses Laravel’s `MemberIntelligenceService` and streams the CSV; it does not invoke Python.

There is no evidence of Python being called by a queue, scheduler, console command, frontend JavaScript, external API, exported file, or persistent Python server. The standalone CLI is technically usable with JSON on stdin, but repository evidence shows Laravel as its application integration point.

## Implemented functionality and evidence

The Python implementation validates the versioned input protocol, enforces limits, identifies invalid nonblank national IDs and phone formats, returns deterministic aggregate counts and safe findings, and reports malformed input with fixed error codes. It does not mutate member data, validate email, generate the Phase 9 CSV, or access the database.

The Laravel source demonstrates an implemented request path from the authorized page to a real `Process::run()` call and back to validated view data. The Laravel feature tests specify the expected command, minimal input, restricted environment, timeout, safe failures, authorization, dataset limit, and that CSV export does not launch Python. Those tests fake subprocess execution, so their source alone is not evidence that the installed interpreter or live process works.

The Python unit tests cover valid and empty input, malformed structures, field findings, non-disclosure of input values, deterministic output, size/count/field limits, and CLI stdout/stderr behavior. The repository test command is documented in the README. **This investigation did not execute Python, run test suites, call the live intelligence page, or inspect a live Python process.** A prior project audit recorded the Python unit suite passing all 10 tests; that was not rerun as part of this discovery, and it does not establish that the present Laravel runtime can locate and execute the configured interpreter. The current runtime state of this integration therefore remains unverified here.

## Security, dependencies, and failure handling

- No third-party Python packages or dependency installation are required.
- The process command uses an argument array and a fixed script path; member data is sent over stdin rather than command-line arguments or temporary files.
- Isolated/no-site Python flags and the reduced environment limit interpreter customization and inherited application-secret exposure.
- Only the three selected member fields enter the Python process. The national ID and phone do cross the local process boundary, so subprocess access is part of the handling of those sensitive values even though the Python code does not persist or return them.
- Input/output sizes, record counts, field lengths, execution time, response schema, record references, finding codes, and count consistency are checked.
- Failures degrade the supplemental Python panel to a generic unavailable message and preserve Laravel findings/export. This is an application-level fallback, not proof of runtime availability.
- The process is synchronous during the page request and reads the eligible dataset into memory. The 5,000-record limit bounds the Python payload; the README notes that Laravel’s larger intelligence calculations also materialize data in memory.
- The default interpreter name depends on deployment PATH; production availability and version must be checked in the environment running Laravel. The repository does not pin an interpreter binary.

## Documentation and Git history

The relevant implementation was introduced in commit `bcad1e7` (`feat: add Python member quality checks and intelligence CSV export`, dated 2026-10-11 in repository history). That commit added the Python package/script/tests, Laravel service/configuration and feature tests, the page integration, export functionality, and README documentation together. Earlier README history described full reporting as outside the Phase 1 foundation; the current Phase 9 text defines the intelligence CSV report and its supplemental Python analysis. No older or deleted Python workflow was found in the available Git history.

## Phase 9 assessment

Against the repository’s current Phase 9 definition, the CSV report is implemented in Laravel and is intentionally separate from Python. The additional Python format-analysis panel is also integrated at source level. The current implementation and current README are consistent; there is no repository evidence that Python was originally intended to generate the CSV or implement a broader analytics/reporting system.

**Assessment: implemented in source; live integration not verified in this investigation.** No repair is justified by the discovered repository evidence. If an external original Phase 9 specification requires additional Python behavior, that specification is not present in the repository and must be compared before changing this design.

## Unanswered questions

- Is the configured Python 3.10+ interpreter installed and visible to the running Laravel process on the target deployment?
- Does a real authorized request to `/members/intelligence` successfully execute Python in the current runtime? This was deliberately not triggered during discovery.
- Are there external project requirements or acceptance criteria for Phase 9 beyond the repository README and Git history?
- What maximum member-register size is expected in production, given the synchronous page request and in-memory Laravel report calculations?
