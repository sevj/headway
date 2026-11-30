# Headway

Headway is a Symfony bundle that keeps the timetable of an application: it runs its recurring jobs on
[Symfony Scheduler](https://symfony.com/doc/current/scheduler.html), records every execution, warns
when a run fails, is missed or lasts too long, and lets an operator run or pause a job.

It is the scheduler of the [Switchyard](https://github.com/sevj/switchyard) suite, next to
[Fluxx](https://github.com/sevj/fluxx) (workflows) and [Tollbooth](https://github.com/sevj/tollbooth)
(APIs). It installs alone.

Requires PHP 8.4, Symfony 7.4 or 8.x, and a database reachable through Doctrine DBAL.

**Status: 0.1.** The application's schedules, the products' maintenance tasks, jobs on schedulable
targets and the back office screens. Expect changes before 1.0 (see *Versioning*). The design is in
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
bin/console switchyard:setup            # every Switchyard product's tables; headway:setup for Headway's alone, --dump-sql for a migration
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

## The other Switchyard products

Through [switchyard-contracts](https://github.com/sevj/switchyard-contracts), installed with Headway:

- **Maintenance tasks.** A product that declares its recurring tasks (`RecurringTaskProviderInterface`)
  gets them run by Headway, without a crontab. With Fluxx: self-heal every 5 minutes, pruning at night,
  the daily recap, and the Observer push when it is configured. Turn one off or reschedule it under
  `headway.product_tasks`.
- **Schedulable targets.** What a product lets operators schedule (`SchedulableTargetProviderInterface`),
  for instance every Fluxx workflow, becomes a job with `headway:schedule`:

  ```
  bin/console headway:targets
  bin/console headway:schedule catalog_sync_2min fluxx.workflow.catalog_sync "2 minutes" --param=channel=shopify
  ```

  The workflow starts with the trigger `headway`, its run page shows which execution started it, and
  the execution stays running until the run ends, then takes its outcome. A running scheduler worker
  picks up a new or changed job within seconds.

Services implementing these interfaces in the application are picked up too (autoconfiguration).

## Back office

The screens live in the Switchyard back office ([switchyard-kit](https://github.com/sevj/switchyard-kit)),
under `/switchyard/headway`: **Jobs** (every job, failing and missed first, with its last runs),
a job's page (definition, next runs, history, run now, pause and resume), **Today** (the day as a
timeline), **Executions** (with output and error) and **Health**. Jobs on targets are created and
changed there too.

Import the routes, with Twig and the kit's bundles enabled:

```yaml
# config/routes/headway.yaml
headway:
    resource: '@HeadwayBundle/config/routes.php'
```

Protect `/switchyard` with the host's firewall. With the Security component, the screens check three
permissions, granted from the suite roles:

| Permission | Roles | Allows |
|---|---|---|
| view | `ROLE_HEADWAY_VIEWER`, `ROLE_HEADWAY_OPERATOR`, `ROLE_SWITCHYARD_ADMIN` | every screen |
| operate | `ROLE_HEADWAY_OPERATOR`, `ROLE_SWITCHYARD_ADMIN` | run now, pause, resume |
| admin | `ROLE_SWITCHYARD_ADMIN` | create, change and delete jobs on targets |

Without the Security component, the firewall alone decides.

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
    product_tasks:                   # the products' maintenance tasks, keyed by task id
        'fluxx.observer_push': { enabled: true, schedule: '*/10 * * * *' }
    jobs:                            # policies of one job, keyed by its id (see headway:list)
        'command:app:import-prices --source=erp': { overlap: wait, max_duration: 600, jitter: 30, environments: [prod] }
    job_ids:                         # pin a job's id, so its history stays when its arguments change
        'command:app:import-prices --source=erp': nightly_prices
```

### Job ids

A job's id comes from what it runs, so it survives a change of schedule:
`command:<command line>` for a console command, `service:<service id>::<method>` for a service
method, `task:<task id>` for a product's maintenance task, `screen:<name>` for a job on a target. Changing the command's arguments changes the id, and the job's history starts again.

### Policies

| Policy | Values |
|---|---|
| `overlap` | `skip`: no new run while the previous one is going, recorded as `skipped_overlap`; `wait`: sent again 30 s later; `allow` |
| `missed` | for runs missed while the scheduler worker was down: `skip` records them as missed; `run_once` runs the last one and records the others; `run_all` runs each |
| `max_duration` | past it, the run is flagged `too_long` (it is not stopped) |
| `jitter` | each run starts after a random delay up to this many seconds, to spread jobs set at the same minute |
| `environments` | the kernel environments the job runs in; empty for every one |

Consecutive missed runs of a job are recorded as one execution with their count.

## Commands

| Command | |
|---|---|
| `headway:list` | the jobs, their schedule, next run and last run |
| `headway:run <job>` | run a job now, recorded as a manual run |
| `headway:pause <job>` / `headway:resume <job>` | a paused job's scheduled runs are skipped |
| `headway:next <job> --count=10` | the next run times |
| `headway:health` | the health checks; exits with 1 when one is critical |
| `headway:targets` | what the installed products let you schedule |
| `headway:schedule <name> <target> <schedule> [--param=k=v] [--overlap] [--missed] [--max-duration] [--timezone]` | create or change a job on a target |
| `headway:unschedule <name>` | delete a job on a target; its history is kept |
| `headway:setup [--dump-sql]` | create or update the tables |
| `headway:detect`, `headway:prune` | Headway's own tasks, run every minute and every night by its schedule |

## Commands the screens may schedule

Mark a console command `#[AsSchedulableCommand]` and suite admins can put it on a schedule from the
screens, with only the options you list. Nobody types a command line.

```php
use Headway\Attribute\AsSchedulableCommand;

#[AsCommand('app:reindex')]
#[AsSchedulableCommand(label: 'Reindex the search', options: [
    'index' => ['choices' => ['products', 'orders'], 'required' => true],
    'full' => ['type' => 'boolean'],
    'since' => ['type' => 'date'],
])]
final class ReindexCommand extends Command { /* … */ }
```

It is listed by `headway:targets` as `app.command.app:reindex`.

## Health checks

- the scheduler worker has not ticked for 90 s (critical: every job is missed);
- runs waited longer than the grace period for a job worker (critical);
- failed or missed runs in the last 24 h (warning);
- a job paused for more than 7 days (info);
- the schedule state and the locks: in memory, on one host (a warning when workers ran on several
  hosts in the last hour), or shared.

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
