# Headway

Symfony bundle that runs, records and watches an application's recurring jobs, on top of Symfony Scheduler and Messenger. Part of the [Switchyard](https://github.com/sevj/switchyard) suite.

This file guides an agent that develops Headway itself. To use Headway in an application, read `README.md`.

Design: `docs/design/headway.md` in the switchyard repository (`../switchyard`), with `docs/design/suite.md` for the suite's conventions, extension points and roles, and `docs/storage.md` for storage. Read the relevant section before starting a feature.

## Workflow

- Default branch: `main`. One feature or fix per branch, cut from it: `feature/<name>`, `fix/<name>`. Never commit on the default branch.
- A branch is merged with `git merge --no-ff` once the feature is complete and `composer qa` is green.
- Merging into the default branch, pushing it, tagging and releasing are asked to the user first. Feature branches can be pushed.
- Git over SSH only (`git@github.com:sevj/headway.git`).
- `CHANGELOG.md` follows Keep a Changelog 1.1.0. The branch fills `[Unreleased]` as it goes, with *Upgrade notes* whenever the host application has something to do; entries are written for the host developer, in full sentences. The release commit turns `[Unreleased]` into the version with its date, then the version is tagged `vX.Y.Z`.
- Commit messages in English, imperative mood, one concern per commit.
- A change another Switchyard package needs (switchyard-kit, switchyard-ui, switchyard-contracts, another product) goes on a branch of that package, never on its default branch.
- A branch that needs an unreleased version of another Switchyard package declares it in `composer.json`, with that package's `vcs` repository (`"no-api": true`): `"sevj/switchyard-kit": "dev-feature/storage as 1.4.0"`, the version being the one it will be released as. `composer install` then works from a fresh clone; the release replaces it with the released constraint.

## Running things

PHP is not installed on the host: everything runs in Docker. `vendor/` and the caches (test kernel, PHPStan, php-cs-fixer) live in Docker volumes, never on the Windows bind mount: it is slow, and it makes Symfony's glob discovery skip classes in kernel tests (false "Cannot autowire" failures). Containers are capped at 2 CPUs.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # cs, stan, deptrac, test
docker compose run --rm php composer test      # PHPUnit only
docker compose run --rm php composer cs-fix
```

- Read the exit code of the command itself (`composer qa; echo $?`), never through a pipe.
- Tests run on Symfony 7.4 and 8.x: `composer update --prefer-lowest` gives 7.4.0.
- `HeadwaySchemaTest` also runs on PostgreSQL and MySQL when `HEADWAY_TEST_POSTGRESQL` or `HEADWAY_TEST_MYSQL` holds a connection URL.
- `spike/` (ignored by git) holds the throwaway Symfony Scheduler spike; its findings are in the design document.
- To see a page, drive headless Edge over CDP as `../tollbooth/scripts/browse.ts` does, on this repository's own port (9475). Never open a visible browser window.

## Architecture

- `HeadwayBundle` extends `AbstractBundle`; configuration under `headway:`.
- Modules under `src/`, boundaries enforced by `deptrac.yaml`:

  | Module | Role |
  | --- | --- |
  | `Attribute` | `#[AsSchedulableCommand]`: a host command operators may schedule from the screens |
  | `Job` | Job descriptions, stable ids (`JobDescriber`), policies, the catalogue of the schedules as declared |
  | `Execution` | Execution records, statuses, storage (`Doctrine\DoctrineStorage`, DBAL only), the job locks (`JobLocks`), detection of missed and too-long runs |
  | `Runtime` | `RunJob` and its handler: taking the job lock, running the task's messages, recording the outcome; `WorkerRegistration` records each worker as it starts |
  | `Schedule` | Taking over the Symfony schedules (`DecorateSchedulesPass`, `HostScheduleDecorator`), the `Planner` that runs in the scheduler worker, Headway's own schedule, the heartbeat |
  | `Dashboard` | Screens and the suite's providers |
  | `Health` | Health checks |
  | `Command` | Console commands |

- The scheduler worker only decides what is due: it sends a `RunJob` message, wrapped in Messenger's `RedispatchMessage`, to the job transport (`headway_jobs`). The job worker runs the work and records the execution. A message yielded by a schedule is handled inside the scheduler worker unless it is redispatched, since it carries a `ReceivedStamp` and Messenger routing does not apply.
- A job's lock lives in the database (`headway_lock`), naming its execution and worker, so it can be taken back: when its execution has ended, when a newer worker started with the same host and pid (`headway_worker`, filled at `WorkerStartedEvent`), or when it expired. `headway:detect` does this every minute, and an operator can release a lock from the job's page. The scheduler's own lock still uses Symfony Lock.
- Host schedules are read by decorating their providers: the host's `#[AsCronTask]` and schedule providers are not changed.
- Symfony 8.2 moved the Scheduler into its own `SchedulerBundle` (pass at priority 8) and unwraps `RedispatchMessage` into a `TransportNamesStamp` in the transport; `DecorateSchedulesPass` runs at -16 so it comes after it in both 7.4 and 8.x.
- Other products reach Headway only through switchyard-contracts' `Schedule` interfaces (recurring tasks, schedulable targets).

## Storage

Tables follow the suite's conventions (`docs/storage.md` in switchyard): dates in switchyard-kit's `utc_datetime_immutable` (written and read in UTC), structured data in `json`, flags in `boolean`, foreign keys inside the product only (none today: a job id may name a job declared in code, absent from `headway_job`). The tables are declared in `Execution\Doctrine\HeadwaySchema` for `switchyard:setup` and `headway:setup`; a change that converts existing rows is an `UpgradeStep` there, named after the version (unique within the product). Hand-written SQL takes table names from the configurable prefix, never literals.

## Suite conventions

- Everything Headway puts in the host is prefixed `headway`: services, parameters, routes (`headway_*`), tables (`headway_*`), transports, cache pools, commands (`headway:*`), translation domain `headway`.
- Back office under `/switchyard/headway/...`, pages extending switchyard-kit's `@SwitchyardKit/shell.html.twig`, drawn only with switchyard-ui components (`sy-*` classes, `sy_*` helpers, `--sy-*` tokens). Check `../switchyard/docs/design/ui-catalog.html` and `suite-pages.html` before drawing a screen.
- States map to tones (ok, running, waiting, warning, bad, neutral, info, off), never to colours.
- A product named on a screen shows its mark (`sy_product()`). Confirmations use `sy-dialog`, never the browser's `alert()` or `confirm()`.
- Roles: `ROLE_HEADWAY_VIEWER`, `ROLE_HEADWAY_OPERATOR`, plus `ROLE_SWITCHYARD_ADMIN`.
- Shortcuts shown: `Ctrl K` (suite search), `/` (page filter). Never `⌘`.
- Every visible string goes through translations, in English and French, with stable keys grouped by screen (`headway.jobs.title`).
- A product never depends on another product: what two products share goes through switchyard-contracts, what appears in the back office through switchyard-kit. Heavy optional dependencies stay in `suggest`, and their adapters are registered only when the library is installed.

## Public API and versioning

Semantic Versioning. The public API is listed in the README's *Versioning* section; everything else is `@internal` and may change in any release.

- Removing or renaming a public class, attribute, interface method, configuration key, command or option is major.
- Adding a method to an interface hosts implement is major, unless it comes with a default.
- New classes, attributes, optional configuration keys, commands and options are minor. Fixes and refactors that keep the public API are patches.
- While the version is `0.x`, a minor may break; its changelog then says so under *Upgrade notes*.

## Code style

- PHP 8.4. `declare(strict_types=1)`, constructor promotion, enums, `final` classes, `readonly` wherever possible.
- Everything in English: code, configuration keys, translation keys, commits.
- Comments say why, never what. PHPDoc only for what PHP types cannot express: generics, array shapes, `@internal`.
- php-cs-fixer with the `@Symfony` rule set, PHPStan at level max, deptrac for the module boundaries.
- Listeners, controllers and handlers stay thin. Logic lives in small services named after their intent, with constructor injection.

## Tests

- Unit tests for code that carries logic (policies, missed-run detection, schedule wording, job ids). No tests for getters or trivial wiring.
- Functional tests through a test kernel for the wiring, the scheduler integration and the screens.
- Layout: `tests/Unit`, `tests/Functional`, `tests/Fixtures`.
