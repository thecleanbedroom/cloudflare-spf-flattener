# Personas run: poka-yoke on src/

> Created: 2026-12-28 08:57 (local)
> Status: Done

Actionable: 9. Debt: 0. Changes: 0 (default mode, nothing fixed).

## Findings

### Zone exclusions fail open

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 2, 5
- **What**: An excluded name with different letter case does not match. An exclusion given as a string instead of a list becomes an empty list. Unknown names in excluded or order are never reported, and a zone listed twice in order is processed twice.
- **Where**: src/AccountFlattener.php:72-92; src/Command/AbstractCommand.php:63-79
- **Why**: A small settings mistake makes the tool rewrite DNS in a zone meant to be protected, silently.
- **How**: Control: throw when excluded or order exists but is not a list of strings. Lower-case and trim both lists and remove duplicates. Throw before any write when a name matches no zone in the account (needs the paging fix from the bug-hunter row first).
- **Priority**: High
- **Effort**: Low
- **Evidence**: Run offline: excluded 'Keep.com' gave 2 writes to keep.com; a string value exited 0 without a message; a duplicate order entry started the zone twice.

### Live records are replaced with no preview and no copy of the old value

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 6
- **What**: The update path logs only that something changed. There is no dry-run mode.
- **Where**: src/ZoneFlattener.php:189-212
- **Why**: The first run replaces a hand-written SPF record. After a bad result the old value cannot be read from the log.
- **How**: Warning: log old and new content at notice level before each update. Control: add a --dry-run option that stops before create and update and prints the planned changes. The option is a design choice for the owner.
- **Priority**: High
- **Effort**: Medium
- **Evidence**: Run offline: the replaced value 'v=spf1 ip4:8.8.8.8 -all' appears nowhere in the log.

### Overlapping runs create duplicate SPF records

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 3
- **What**: Search and create are separate steps, and nothing stops a second run between them.
- **Where**: src/ZoneFlattener.php:156-157, 165-166, 183-184; src/Command/AccountFlatten.php:28; src/Command/ZoneFlatten.php:29
- **Why**: Duplicates make every later run fail with 'Multiple SPF records' until someone cleans up. Two v=spf1 records at one name are also an SPF error for receivers.
- **How**: Control on one host: take a non-blocking flock() on a lock file at command start and exit with a clear message when it is held. Runs on different hosts stay possible, which the API gives no simple way to prevent.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline with a nested second run: two spf1.a.com records, then an exception on the next run. Whether the live API rejects an identical duplicate was not tested.

### A sub-record pattern without # silently drops addresses

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 4
- **What**: The public `$pattern` parameter needs a '#', but nothing checks it. Without it all chunks get the same name and only the last one survives.
- **Where**: src/ZoneFlattener.php:138, 133
- **Why**: Legitimate senders lose authorization with no error.
- **How**: Control: throw InvalidArgumentException at the start of flatten() unless the pattern contains exactly one '#'.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline with pattern 'spf' and a 120 character limit: 4 of 20 addresses written. The CLI always uses the safe default.

### Settings are not validated as a whole before work starts

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 1, 2
- **What**: A channel name is turned into a class name, so any class in Logger is accepted. The ssl check is loose, so JSON true passes. A file holding null fails with a PHP type error.
- **Where**: src/Command/AccountFlatten.php:36-42; src/Logger/Email.php:82; src/Command/AbstractCommand.php:38-42
- **Why**: Notifications can be off while the run reports success.
- **How**: Control: use a fixed map from channel name to class. Pass true as third argument to in_array(). Throw when the decoded settings are not an array.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: channel 'multiOutput' exited 0, ssl true was accepted, null gave a return type error.

### Normal conditions raise warnings

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 7
- **What**: A zone without a stub logs two warnings, and each excluded zone logs one.
- **Where**: src/ZoneFlattener.php:122, 147; src/AccountFlattener.php:90
- **Why**: With log_level warning, as in settings.json.example, every run sends mail. Real problems get ignored.
- **How**: Log 'no stub' once as notice, and exclusions as info. Keep warning for conditions that need action.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: 2 warnings for one zone without a stub.

### Notification subject shows the threshold, not the severity

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 8
- **What**: The subject uses the configured log_level.
- **Where**: src/Logger/Email.php:32, 40
- **Why**: A critical failure arrives with the subject 'Warning'.
- **How**: Use the most severe level among the filtered entries.
- **Priority**: Medium
- **Effort**: Low
- **Evidence**: Run offline: one critical entry gave the subject '[Cloudflare SPF Flattener] Warning'.

### Sub-records no longer needed stay published

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 6
- **What**: When the number of chunks drops, the extra sub-records are neither removed nor reported.
- **Where**: src/ZoneFlattener.php:151-162
- **Why**: Stale address lists stay in DNS and could be included again by hand. The live primary no longer uses them.
- **How**: Detection: look up the next index after the last chunk and log a warning naming the leftover record. Deleting it automatically would be stronger but riskier, so leave that to the owner.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Run offline: spf2.a.com stayed after the split shrank to one.

### New records are created without the do-not-edit comment

- **Class**: Actionable (not fixed, report-only run)
- **Persona**: 9
- **What**: Only updates set the comment. The SDK addRecord() has no comment argument.
- **Where**: src/ZoneFlattener.php:183-187, 197
- **Why**: The warning is missing exactly when a record is new. A manual edit is lost on the next run.
- **How**: Create the record with a direct adapter post, as listRecords() already does for reads, and share one payload builder with the update path.
- **Priority**: Low
- **Effort**: Low
- **Evidence**: Run offline: comment absent in the create payload and present in the update payload.

## Accepted

- zone:flatten ignores the exclusion list: the domain is named explicitly on the command line.
- apiToken and zone are both strings in the ZoneFlattener constructor and could be swapped: a swap fails at the first lookup, before any write.

## Skill checklist

| Item | Verdict | Evidence |
| --- | --- | --- |
| Contact: can the wrong thing fit? | fail | Channel names, ssl true, pattern, exclusion case |
| Fixed-value: can an incomplete set pass? | fail | Dropped chunks, unknown zone names, leftover sub-records |
| Motion-step: can steps run out of order or overlap? | fail | No lock. Sub-records are written before the primary, which is right |
| Source inspection first | partial | Email validates its settings on construction; zones and channels are not validated |
| Rung stated for each device | pass | Named in each How field |

## Per-persona summary

| # | Persona | Result |
| --- | --- | --- |
| 1 | Structure & Naming Architect | Channel name selects any class |
| 2 | Fresh Eyes & Clarity | Exclusion shape dropped |
| 3 | Consistency & Long-Term Maintenance | Overlapping runs |
| 4 | Contracts & Compatibility | Pattern without # |
| 5 | Security & Resilience | Exclusion case |
| 6 | Data Integrity Guardian | No old value or preview, leftover sub-records |
| 7 | Scale & Performance | Routine warnings |
| 8 | Ops/SRE | Subject severity |
| 9 | Developer Experience Advocate | Missing comment on create |
| 10 | Testing Expert | Nothing new |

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

- Concurrency was simulated by nesting one run inside another, not with real processes.
