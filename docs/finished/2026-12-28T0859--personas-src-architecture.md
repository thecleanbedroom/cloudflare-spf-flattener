# Personas run: architecture on src/

> Created: 2026-12-28 08:59 (local)
> Status: Done
> Findings: ../2026-12-28T0859--personas-src-architecture-review.md

Actionable: 3. Debt: 1. Changes: 0 (default mode, nothing fixed).

## Findings

### A failed run can remove authorized senders from the live SPF record

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 5, 6, 9, 10
- **What**: Records are updated one by one. When an address is added near the front, others move to the next sub-record. If the run stops in between, a moved address is in neither.
- **Where**: src/ZoneFlattener.php:151-170
- **Why**: Mail from that sender can fail SPF until a later run succeeds. The same gap exists briefly in every successful run that moves addresses.
- **How**: Compute all changes first, then apply them. Option A: send them in one call to the Cloudflare batch endpoint. It is all or nothing in the database, but propagation is not atomic. Option B: keep single calls and write the last sub-record first, which only helps for some moves. Option C: write a new set of names, then switch the primary, which needs cleanup. A is the simplest; the owner should decide.
- **Priority**: High
- **Effort**: Medium
- **Evidence**: Run offline with a failure on the second update: ip4:10.0.0.4 was published before and missing after. Batch behavior is from the Cloudflare docs.

### zone:flatten ignores notification settings

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4, 8
- **What**: Only AccountFlatten attaches the configured channels. ZoneFlatten takes the same settings file but logs to the console only.
- **Where**: src/Command/ZoneFlatten.php:29-45, compare src/Command/AccountFlatten.php:35-42
- **Why**: A scheduled single-zone run fails without the mail the settings promise.
- **How**: Move the channel setup to AbstractCommand and call it from both commands.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Read only.

### README and example settings do not match the code

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 2
- **What**: settings.json.example has a trailing comma and is not valid JSON. The README calls addExclude(), but the method is addExcluded().
- **Where**: settings.json.example:5-6; README.md:38; src/AccountFlattener.php:34
- **Why**: Copying either one fails at once.
- **How**: Remove the comma and correct the method name in the README.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run: json_decode reports a syntax error, and method_exists is false for addExclude.

### Zone ordering relies on public DNS already showing the previous write

- **Class**: Debt (not fixed, report-only run)
- **Persona**: 3
- **What**: The order option exists for zones that include each other. The second zone resolves its include through public DNS moments after the first was written, so it can read the old value.
- **Where**: src/AccountFlattener.php:72-95; lookups start at src/ZoneFlattener.php:131
- **Why**: The second zone can stay one run behind, which delays adding or removing a sender. The README says this was never tested. It is debt because the resolver lives in the midweste/spf-lib-flattener package.
- **How**: 1. Let the flattener package accept a resolver, which spf-lib already supports in its Decoder. 2. Pass one that answers for names written in this run from memory. 3. Until then, state in the README that dependent zones may need a second run.
- **Priority**: Low
- **Effort**: High
- **Evidence**: Read only: the vendor code uses dns_get_record(). Actual delay was not measured.

## Accepted

- No ADRs: too small a tool to need them. The write strategy is worth a short README note.
- Zones run one after another: enough for a scheduled job.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Requirements understood | pass | README states the 10 lookup limit as the goal |
| Constraints identified | partial | 2048 characters is used, the reason is not recorded |
| Trade-offs analysed | fail in the project | Done here for the write finding |
| Simpler alternatives considered | pass | No extra layers proposed |
| ADRs for significant decisions | fail, accepted | None exist |
| Pattern fits the team | pass | Plain classes for a small tool |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Nothing, size fits the problem |
| 2 | Fresh Eyes & Clarity | README and example errors |
| 3 | Consistency & Long-Term Maintenance | Zone ordering |
| 4 | Contracts & Compatibility | zone:flatten notifications |
| 5 | Security & Resilience | Leads to the write finding |
| 6 | Data Integrity Guardian | Lost address after a partial run |
| 7 | Scale & Performance | Nothing |
| 8 | Ops/SRE | Same as contracts |
| 9 | Developer Experience Advocate | Options for the write fix |
| 10 | Testing Expert | Supports the write finding |

## QA and risk

- `php -l` on all 9 src files and the bin file: no syntax errors (PHP 8.3.38).
- No test suite, linter or static analysis config exists, so nothing else could run. Coverage is 0 percent.
- Risk estimate, from a token count at 0 percent coverage:

```
CRAP(0% cov)=132 cc=11 lines=25 Email.php::setSettings:54
CRAP(0% cov)=72 cc=8 lines=24 ZoneFlattener.php::addUpdateRecord:176
CRAP(0% cov)=72 cc=8 lines=20 AccountFlattener.php::flatten:67
CRAP(0% cov)=42 cc=6 lines=22 ZoneFlattener.php::flatten:138
CRAP(0% cov)=42 cc=6 lines=18 AccountFlatten.php::execute:28
CRAP(0% cov)=20 cc=4 lines=11 Email.php::__destruct:27
CRAP(0% cov)=20 cc=4 lines=10 ZoneFlattener.php::getDnsTxtSearch:81
CRAP(0% cov)=20 cc=4 lines=8 ZoneFlattener.php::txtRemoveQuotes:100
```

## Limits

- The batch endpoint was read about, not called.
- Real DNS propagation times were not measured.
