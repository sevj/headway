# Changelog

All notable changes to the **headway** bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). See the *Versioning* section
of `README.md` for the definition of the public API.

## [Unreleased]

## [1.5.0] - 2026-12-10

### Added
- Headway gives a **Scheduled jobs** section to the suite's digests (Flagman), through switchyard-contracts'
  `Digest\DigestSectionProviderInterface`: the executions scheduled during the period by outcome (succeeded, failed,
  missed, too long, skipped for an overlap), and the latest that failed, were missed or ran too long with the reason
  and a link to each. A period without execution is left out of the digest. It is registered when
  switchyard-contracts 1.8 is installed.

## [1.4.0] - 2026-12-09

### Added
- With switchyard-kit 1.10, the suite's MCP server offers coding agents two Headway tools, read-only and limited to
  what the dashboard shows: `headway_list_jobs` (each job's schedule, where it was declared, its next run, whether it
  is paused, its last finished execution and how many failed in a row, those needing attention first) and
  `headway_list_executions` (the runs, filtered by job, status or window, or one by its reference, with the trigger,
  duration, exit code, error and what each one started). They never return a command's output. They come with the
  dashboard; nothing to configure.

## [1.3.0] - 2026-12-06

### Added
- Every route of Headway carries the suite's route zone in its defaults, `_zone: Switchyard` and `_subzone: Headway`, so a tool
  that groups the application's routes, such as Hotbox, files them under Switchyard › Headway with nothing for the host to declare.
- With switchyard-contracts 1.7, a job execution's cause also names the job it belongs to (`headway:job:{id}`,
  `CurrentOriginProviderInterface`). Signalbox counts the job's calls on that job's link, one row per job instead of
  one per execution.

### Changed
- Headway's home page tells the day, in the form every Switchyard product now shares: the verdict (the failures, else
  the jobs late or stuck) with the day's runs, those going on and the next launch; the runs hour by hour since
  midnight with the failures in red and, after the current hour, the launches planned until midnight in a lighter
  bar (switchyard-ui's `sy_pulse()`); the jobs to handle, failed first, then those whose last run did not start or
  runs past its maximum duration, and the critical checks (five, then a link to the jobs); and, under "Right now",
  the runs going on then the last that ended of each job. The day is counted by hour in one grouped query; the jobs'
  last runs are those the jobs screen already reads.

### Upgrade notes
- The home page needs switchyard-ui 1.8 (`sy_pulse()`, `Switchyard\Ui\Chart\DayPulse`).

### Fixed
- The day page no longer reads every execution of the day: a frequent job is drawn as one band from its first run,
  with only its failures on it, and the storage now leaves its other successes out of the query.
- A Headway page no longer reads the day's counts, the paused jobs and the heartbeats twice, once for itself and once
  for the product's health in the suite's shell: the storage keeps what it read for the request (a write, the end of
  the request or five seconds forget it).
- The suite's link activity (general page, partner page, yard plan) counts each job's executions in the database
  instead of reading every execution of the hour: some 500 rows on the demo.

## [1.2.1] - 2026-12-04

### Changed
- Far fewer queries on the screens and on the suite's pages. The last runs of every job are read in one query, the
  executions another page names are read together (switchyard-kit 1.7.1), the jobs created in the screens are read
  once per request, and the health checks run once when several parts of a page ask for them.
- Requires switchyard-kit 1.7.1.

## [1.2.0] - 2026-12-01

### Added
- Each execution is the subject of its line on the suite's activity page (switchyard-kit 1.6), so what it started
  shows its own line, with what that caused.

### Changed
- Another product's object (what an execution started, the run whose failure a note tells) shows with its
  product's mark and its label alone, no longer repeating the product's name; an object no product resolves shows
  its type and id instead of its raw reference.
- The sentences that name a product (Fluxx exposing its workflows) show the product's mark.

### Upgrade notes
- Requires switchyard-kit 1.6, switchyard-ui 1.7 and switchyard-contracts 1.6.

## [1.1.0] - 2026-12-01

### Added
- An execution's page shows what it started in the other Switchyard products: the Fluxx run a job launched, the calls
  it made through Signalbox, the alerts Flagman raised about it. It is switchyard-kit's "Started" block
  (`sy_caused()`), asked about `headway:execution:<id>`; nothing shows when nothing was started.

### Upgrade notes
- Needs switchyard-kit 1.5.

## [1.0.0] - 2026-11-30

### Added
- One run of a job at a time, through a lock kept in the database (`headway_lock`, created by `switchyard:setup`)
  that names the execution and the worker holding it, as Fluxx does. A lock left by a worker that stopped mid-job
  (a container restarted, a process killed) is taken back as soon as it is known: when the execution it protected
  is over, when a newer worker started in its place (workers record themselves in `headway_worker`), or when it
  expires. The run it protected is then marked failed with the reason, instead of every next run being skipped
  as an overlap for up to an hour. `headway:detect` takes such locks back every minute, and an operator can release
  a job's lock from its page. The Symfony lock factory (`headway.lock_factory`) still keeps one scheduler worker at
  a time.
- A run that follows a target (a Fluxx workflow) ends as soon as the target dispatches switchyard-contracts'
  `TargetFinished`, instead of on the detector's next poll, about a minute later. The poll stays the safety net.
- The suite's links (switchyard-contracts' experimental `Link`, drawn by switchyard-kit's yard plan): each job
  declares that it schedules its target, whether it comes from `headway.schedule` (`config:…`), the screens
  (`screen:…`) or a product's tasks (`task:<product>.…`, drawn as that product's maintenance). A job on one of the
  application's commands has no target of its own: a `#[Link]` on the command starts from the jobs that run it.
  Headway tells what went through from its executions, and a run recorded as a cause by another product
  (`headway:execution:<id>`, a Signalbox call made by a command) counts for its job.

- Signals for Flagman (with switchyard-contracts): a run that failed (`headway.job.failed`), did not start (`headway.job.missed`) or runs too long (`headway.job.too_long`), by job, whoever records it: the execution store is decorated when the contracts are there. A stopped scheduler already alerts through the suite's health.
- A job's page shows "Create an alert…" when Flagman is installed and the user may create rules: the rule editor opens on the job's failures (switchyard-kit's `sy_alert_rule_url()`, needs switchyard-kit 1.4: raise the constraint at release).
- A home page, the entry of Headway (`/switchyard/headway/`, first item of the menu and the product's home route). It says in one large sentence how Headway is doing, and holds links only, no actions:
  - when something fails: the jobs whose last run failed (to the failed execution) and the critical checks, such as a scheduler worker gone silent (to the health page), each with its detail and time, and one button to the failures. A missed or too long run and a paused job stay on their screens;
  - else, when a job runs: which one and for how long;
  - else, the next launch.

  No figures: they stay on the jobs and executions screens. It refreshes itself with the live indicator.

### Changed

- The Health page is gone, and so is its menu item: Headway's health is its block of the Switchyard suite's general page (`/switchyard#headway`, switchyard-kit's `ProductHealthDetailsProviderInterface`), where `/health` leads with a 301. The block shows the next launch in its head, the checks (failed and missed runs lead to the executions screen, paused jobs to the jobs), and how many jobs there are and how many are paused. The home page's critical checks lead to the block. `headway:health` stays.
- The screens use switchyard-ui's building blocks instead of their own: `.sy-split`, `.sy-pad`, `.sy-ph .more`, `.sy-strip`, `.sy-bars` (durations), `.sy-inline-form`, `.sy-text-bad`, `.sy-tr .clamp` (an outcome keeps 2 lines in the lists), `.wrap` (a long job id no longer runs under the source chip). Needs switchyard-ui 1.4.
- Schedule a target shows the parameters of the chosen target only (switchyard-ui `data-show-for`).
- The timeline's legend names all its marks (frequent jobs' band and next runs, next runs, missed or too long, paused), and its lane names get more room, the whole name in a tooltip; on a phone the name column narrows.
- The Today page leaves the menu. It is now **Days** (yesterday, today, tomorrow), reached from the home page ("The day, hour by hour →"); its URL stays `/today`.

- The jobs and executions lists show the suite's live indicator (switchyard-ui `sy_live()`, needs switchyard-ui 1.4: raise the constraint at release): refreshed every 5 s instead of 10, with the time of the last refresh, a bar up to the next one, and a failed or lost connection said and retried. The jobs page also refreshes its figures. `headway.js` and the `live.*` labels are gone.
- Jobs: the source column is wide enough for a product's name, and the next run says how long is left ("in 4 min").
- Executions: 50 a page with page links that keep the filters, the count of every matching execution in the subtitle and "1–50 of 640" in the footer, instead of the newest 200 only.

- Typed columns, as in the rest of the Switchyard suite: every time is a date column (switchyard-kit's
  `utc_datetime_immutable`, PostgreSQL `timestamp`, MySQL `datetime`, written and read in UTC) instead of a
  `Y-m-d H:i:s` string, and `parameters` (executions and screen jobs) is a `json` column instead of text.
- The tables are declared to switchyard-kit (`HeadwaySchema`, tag `switchyard.schema`): `bin/console switchyard:setup`
  creates and updates them with the other products' tables. `headway:setup` stays and does the same for Headway alone.
  Needs switchyard-kit's `feature/storage` (raise the constraint at release).

### Upgrade notes

- Run `bin/console switchyard:setup` (or `headway:setup`) once after the upgrade: it converts the existing rows
  in place (upgrade step `0.7-typed-columns`, recorded in `switchyard_schema_version`). With `--dump-sql`, the
  conversion is part of the SQL to put in a migration. Breaking for anyone who reads Headway's tables directly:
  times are dates and `parameters` is JSON.
- `ExecutionStoreInterface::search()` takes an `$offset` after `$limit`, and the interface gains `count()` (same criteria, no limit). An application with its own execution store adds both.

## [0.6.1] - 2026-11-29

### Fixed

- The schedule lock lives 30 s past its worker's last tick instead of Symfony's 300 s default: after a crash or a killed container, the next scheduler worker takes over at the next due run (plus 30 s) instead of up to ten minutes later with no job scheduled. Symfony keeps refreshing it up to the next run while the worker lives.

## [0.6.0] - 2026-11-29

### Added

- While a job runs, Headway tells the other Switchyard products that its execution is the cause of what they record (`headway:execution:{id}`, through switchyard-contracts' `CurrentCauseProviderInterface`): Signalbox links each outbound call to the job execution that made it.

## [0.5.0] - 2026-11-28

### Changed
- Requires switchyard-kit 1.0 and switchyard-ui 1.0, the suite's first stable versions, and accepts
  sevj/switchyard-contracts 1.0. The asset route comes from switchyard-ui's route type instead of a copy.

## [0.4.2] - 2026-11-28

### Fixed
- The back office pages have Headway's favicon.

## [0.4.1] - 2026-11-28

### Changed
- Accepts sevj/switchyard-contracts 0.2 and 0.3 as well as 0.1, so a host can install the products that
  need the newer contracts (Fluxx and Tollbooth link API calls with the runs they start through 0.2).

## [0.4.0] - 2026-11-28

### Added
- Operators cancel a run from its page: a run waiting in the queue never runs, and a run that follows
  work started in another product stops following it (that work keeps going there). A run going on in
  a worker cannot be stopped from the screens, so it has no Cancel button. The confirmation says which.
- The jobs and executions lists refresh every 10 seconds, with a Pause button.
- Commands marked `#[AsSchedulableCommand]` become targets that suite admins can schedule, with only
  the options the attribute lists; their type and choices are checked, and Headway runs the command in
  the job worker and records its output like any command.
- Health checks tell where the schedule state and the locks live: in memory (state: critical; locks:
  warning), on one server (fine on one host, a warning when workers ran on several hosts in the last
  hour), or shared. Locking turned off is a warning.
- Two policies per job: `jitter` (each run starts after a random delay up to N seconds) and
  `environments` (the kernel environments the job runs in), under `headway.defaults`, `headway.jobs`,
  and on jobs on targets (`headway:schedule --jitter --environment`, and the form).
- `headway.job_ids` pins a job's id ("command:app:import --source=erp": nightly_import), so its history
  stays when its arguments change.

### Changed
- The day's timeline names each job's schedule in words, and draws the next runs of jobs every 15
  minutes or more often as a dotted line instead of dense marks. The duration bars of successful runs
  are green.

### Upgrade notes
- Run `bin/console headway:setup` (or put `headway:setup --dump-sql` in a migration): it adds the
  `jitter` and `environments` columns to `headway_job`.

## [0.3.0] - 2026-11-28

### Added
- A job that belongs to another product of the suite shows it, with its mark, on every screen: the
  product's maintenance tasks and the jobs on its targets (a Fluxx workflow) carry the product's mark
  beside their name and a chip with its name in the jobs list, the job's page, the executions, an
  execution's page and the day's timeline. What a run started there (a Fluxx run) is a link with the
  product's mark on the execution's page.

### Changed
- On the suite's home page, Headway's card lists the next runs of the application's jobs and of the
  jobs on targets, leaving out Headway's own and the products' maintenance tasks, and its figure labels
  no longer wrap ("Failed 24 h"). Its group in the suite search is "Jobs".

## [0.2.0] - 2026-11-28

### Added
- With switchyard-kit 0.3, Headway feeds the suite pages: its health checks on the suite's health page
  and in "needs attention", its card on the home page (runs, failures and missed runs of the last
  24 hours, and the next runs), its failed, missed, too long and hand-started runs in the suite's
  activity, and its jobs in the suite search (Ctrl K), by name, command, service or target. With the
  kit 0.2, nothing changes.

### Fixed
- Intervals written in minutes, hours or days ("every 2 minutes") were shown in English in every
  language; they now read in the reader's language like cron schedules.

## [0.1.2] - 2026-11-28

### Fixed
- With the Security component installed, every screen answered 403, even to a suite admin: the voter
  that grants Headway's permissions from the suite roles was never registered. It is now, and a test
  application with a firewall checks each role.
- Saving a job on a target with an unchanged definition (`headway:schedule` run again at each
  deployment) no longer postpones its next run, and intervals now run at fixed times ("every 2 minutes"
  at :00, :02…) instead of counting from the moment the scheduler worker built the schedule.

### Added
- `headway:execution:{id}` and `headway:job:{id}` references resolve to their pages, so a Fluxx run
  started by Headway links back to the execution that started it.

## [0.1.1] - 2026-11-28

### Changed
- Headway installs with switchyard-kit 0.3 as well as 0.2, so it sits next to the Fluxx and Tollbooth
  versions that require the kit's 0.3 line.
- switchyard-ui 0.1.8 or later is required: the figures at the top of the screens now use its shared
  style instead of Headway's own copy. They look the same.

## [0.1.0] - 2026-11-28

### Added
- Headway takes over the application's Symfony schedules (`#[AsCronTask]`, `#[AsPeriodicTask]`,
  `#[AsSchedule]` providers) without any change to them: the scheduler worker sends each due run as
  a `RunJob` message to the `headway_jobs` transport (or the transports the task named), and the job
  worker runs it. `headway.host_schedules` limits which schedules are taken over.
- Every run is recorded in the `headway_execution` table: scheduled time, start, end, duration,
  worker, exit code, the last lines of output (`headway.output_lines`), the error, and the trigger
  (schedule, manual, catch-up).
- Policies per job, with defaults under `headway.defaults` and overrides under `headway.jobs`:
  overlapping runs (`skip`, `wait`, `allow`), runs missed while the scheduler worker was down
  (`skip`, `run_once`, `run_all`), and a maximum duration past which a run is flagged too long.
- Detection of runs that no job worker picked up within `headway.missed_run_grace`, and of runs past
  their maximum duration, by Headway's own schedule (`scheduler_headway`), which also prunes old
  executions (`headway.retention`).
- Health checks for the scheduler worker's heartbeat, runs stuck in the job transport, recent
  failures and misses, and long pauses.
- Commands: `headway:setup`, `headway:list`, `headway:run`, `headway:pause`, `headway:resume`,
  `headway:next`, `headway:health`, `headway:detect`, `headway:prune`.

- The maintenance tasks the installed Switchyard products declare (switchyard-contracts'
  `RecurringTaskProviderInterface`) run in Headway's schedule; `headway.product_tasks` turns one on or
  off or reschedules it.
- Jobs on schedulable targets (`SchedulableTargetProviderInterface`, Fluxx workflows for instance):
  `headway:targets`, `headway:schedule`, `headway:unschedule`. Such a job stays running until the work
  it started ends, and its overlap policy holds until then. A running scheduler worker reloads them.

- The back office screens under `/switchyard/headway`, in the Switchyard shell, in English and
  French: jobs, a job's page, today's timeline, executions, an execution's page, health, and the form
  that schedules a target. Operators run, pause and resume jobs there; suite admins create and change
  jobs on targets. Import `@HeadwayBundle/config/routes.php`.

### Upgrade notes
- Create the tables with `bin/console headway:setup`, or put the output of
  `headway:setup --dump-sql` in a migration.
- Declare the `headway_jobs` transport and run a worker on it, and read `scheduler_headway` with the
  scheduler worker: `messenger:consume scheduler_default scheduler_headway`.
- Symfony's scheduler events now fire for `RunJob` messages, in both workers (see the README).
