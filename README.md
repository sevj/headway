# Headway

Headway is a Symfony bundle that keeps the timetable of an application: it runs its recurring jobs on
[Symfony Scheduler](https://symfony.com/doc/current/scheduler.html), records every execution, warns
when a run fails, is missed or lasts too long, and lets an operator run or pause a job.

It is the scheduler of the [Switchyard](https://github.com/sevj/switchyard) suite, next to
[Fluxx](https://github.com/sevj/fluxx) (workflows) and [Tollbooth](https://github.com/sevj/tollbooth)
(APIs). It installs alone.

Requires PHP 8.4, Symfony 7.4 or 8.x, and a database reachable through Doctrine DBAL.

**Status: in development.** The core works from the console. The back office screens, the suite's
maintenance tasks and the jobs created from the screens come next. The design is in
[docs/design/headway.md](https://github.com/sevj/switchyard/blob/main/docs/design/headway.md) of the
Switchyard repository.

## How it works

Headway takes over the application's Symfony schedules **without any change to the code**: every
`#[AsCronTask]`, `#[AsPeriodicTask]` and `#[AsSchedule]` provider keeps its triggers. When a task is
due, the scheduler worker no longer runs it: it records a queued execution and sends a `RunJob`
message to a Messenger transport. A job worker runs the task and records how it went.

```
scheduler worker   messenger:consume scheduler_default scheduler_headway   decides what is due
        │ RunJob
job transport      headway_jobs (or the transports the task named)
        │
job worker         messenger:consume headway_jobs                           runs and records
```

So a long job never delays the others, every run is in the database (scheduled time, start, end,
duration, worker, exit code, the last lines of output, the error), and runs that never happened are
recorded too.

## Installation

Headway is not on Packagist yet: declare its repository in the application's `composer.json`, then
require it.

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/sevj/headway" }
]
```

```
composer require sevj/headway
```

Enable the bundle in `config/bundles.php` if Flex did not:

```php
Headway\HeadwayBundle::class => ['all' => true],
```

Declare the job transport, create the tables, and run the two workers:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            headway_jobs: '%env(MESSENGER_TRANSPORT_DSN)%'
```

```
bin/console headway:setup               # or headway:setup --dump-sql for a migration
bin/console messenger:consume scheduler_default scheduler_headway
bin/console messenger:consume headway_jobs
```

`scheduler_headway` is Headway's own schedule (its detection and pruning tasks). Read every schedule
of the application with the same scheduler worker.

### What the scheduler worker needs

- **A shared state.** Headway stores where each schedule stopped in a cache pool (`cache.app` by
  default). A restarted worker then replays the runs it missed, and Headway applies each job's
  missed-run policy. Without it, a restarted worker starts from "now" and the missed runs are
  invisible. With several servers, use a pool they share (Redis, database).
- **A lock.** Headway locks each schedule with the `lock.factory` service, so only one scheduler
  worker sends runs, and locks each job to prevent overlapping runs. With several servers, use a
  lock store they share (Redis, database), not `flock` or `semaphore`.

## Configuration

```yaml
headway:
    transport: headway_jobs          # where runs are sent; a task that names transports keeps them
    connection: default              # DBAL connection name, or a service id
    table_prefix: headway_
    host_schedules: []               # schedules to take over; empty takes them all
    state_pool: cache.app
    lock_factory: lock.factory       # null turns locking off
    missed_run_grace: 120            # seconds before a run that did not start counts as missed
    output_lines: 50                 # lines of output kept per execution
    retention: { executions: 30, failures: 90 }   # days
    defaults:
        overlap: skip                # skip, wait or allow
        missed: run_once             # skip, run_once or run_all
        max_duration: ~              # seconds; a run past it is flagged too long
    jobs:                            # policies of one job, keyed by its id (see headway:list)
        'command:app:import-prices --source=erp': { overlap: wait, max_duration: 600 }
```

### Job ids

A job's id comes from what it runs, so it survives a change of schedule:
`command:<command line>` for a console command, `service:<service id>::<method>` for a service
method. Changing the command's arguments changes the id, and the job's history starts again.

### Policies

| Policy | Values |
|---|---|
| `overlap` | `skip`: no new run while the previous one is going, recorded as `skipped_overlap`; `wait`: sent again 30 s later; `allow` |
| `missed` | for runs missed while the scheduler worker was down: `skip` records them as missed; `run_once` runs the last one and records the others; `run_all` runs each |
| `max_duration` | past it, the run is flagged `too_long` (it is not stopped) |

Consecutive missed runs of a job are recorded as one execution with their count.

## Commands

| Command | |
|---|---|
| `headway:list` | the jobs, their schedule, next run and last run |
| `headway:run <job>` | run a job now, recorded as a manual run |
| `headway:pause <job>` / `headway:resume <job>` | a paused job's scheduled runs are skipped |
| `headway:next <job> --count=10` | the next run times |
| `headway:health` | the health checks; exits with 1 when one is critical |
| `headway:setup [--dump-sql]` | create or update the tables |
| `headway:detect`, `headway:prune` | Headway's own tasks, run every minute and every night by its schedule |

## Health checks

- the scheduler worker has not ticked for 90 s (critical: every job is missed);
- runs waited longer than the grace period for a job worker (critical);
- failed or missed runs in the last 24 h (warning);
- a job paused for more than 7 days (info).

## Moving from a crontab

- A crontab line running a console command: add `#[AsCronTask('0 6 * * *')]` (or
  `#[AsPeriodicTask]`) to the command and delete the line.
- An existing `#[AsCronTask]`: nothing to do, it appears in `headway:list`.

## Notes for applications that already use Symfony Scheduler

- Symfony's `PreRunEvent`, `PostRunEvent` and `FailureEvent` still fire, but twice: in the scheduler
  worker for the `RunJob` that is sent (there `PostRunEvent` means "sent", not "done"), and in the job
  worker for `RunJob`. In both, `getMessage()` is the `RunJob`, not the task's own message. Listen to
  Headway's records instead.
- `process_only_last_missed_run` is replaced by the `missed` policy.

## Versioning

Headway follows [Semantic Versioning](https://semver.org/). The public API is made of the attributes,
interfaces and value objects meant for host code, the `headway.*` configuration keys, the console
command names and options, and the database schema (every change comes with its SQL in the
changelog). Everything else is internal and marked `@internal`. While the version is `0.x`, a minor
release may break the public API; the changelog then says so under *Upgrade notes*.

## License

MIT, see [LICENSE](LICENSE).
