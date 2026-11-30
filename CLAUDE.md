# Headway

Symfony bundle that runs, records and watches an application's recurring jobs, on top of Symfony Scheduler and Messenger. Third product of the Switchyard suite.

Design: `docs/design/headway.md` in the switchyard repository (`../switchyard`), with `docs/design/suite.md` for the suite's conventions, extension points and roles. Read the design's section before starting a feature.

## Workflow

- One feature or fix per branch, cut from `main`: `feature/<name>`, `fix/<name>`. Never commit feature work on `main`.
- A branch is merged into `main` with `git merge --no-ff` once the feature is complete and `composer qa` is green.
- Pushing `main`, tagging and releasing are asked to the user first. Feature branches can be pushed.
- Git over SSH only (`git@github.com:sevj/headway.git`).
- The branch fills the `[Unreleased]` section of `CHANGELOG.md` as it goes. At merge time, the release commit on `main` turns `[Unreleased]` into the new version with its date, then the version is tagged `vX.Y.Z`.
- Commit messages in English, imperative mood, one concern per commit.

## Running things

PHP is not installed on the host: everything runs in Docker. `vendor/` and the caches (test kernel, PHPStan, php-cs-fixer, OPcache) live in Docker volumes, never on the Windows bind mount, which is slow and breaks Symfony's glob discovery in kernel tests. The `php` service is capped at 2 CPUs.

```
docker compose run --rm php composer install
docker compose run --rm php composer test      # PHPUnit
docker compose run --rm php composer stan      # PHPStan, level max
docker compose run --rm php composer cs        # php-cs-fixer dry run
docker compose run --rm php composer cs-fix
docker compose run --rm php composer deptrac   # module boundaries
docker compose run --rm php composer qa        # all of the above
```

`spike/` (ignored by git) holds the throwaway Symfony Scheduler spike; its findings are in the design document.

To see a page, drive headless Edge over CDP as `../tollbooth/scripts/browse.ts` does, on a port no other project uses (not 9473 or 9474). Never open a visible browser window.

## Architecture

- `HeadwayBundle` extends `AbstractBundle`; configuration under `headway:`.
- Modules under `src/`, boundaries enforced by `deptrac.yaml`:

  | Module | Role |
  | --- | --- |
  | `Job` | Job descriptions, stable ids (`JobDescriber`), policies, the catalogue of the schedules as declared |
  | `Execution` | Execution records, statuses, storage (`Doctrine\DoctrineStorage`, DBAL only), detection of missed and too-long runs |
  | `Runtime` | `RunJob` and its handler: overlap lock, running the task's messages, recording the outcome |
  | `Schedule` | Taking over the Symfony schedules (`DecorateSchedulesPass`, `HostScheduleDecorator`), the `Planner` that runs in the scheduler worker, Headway's own schedule, the heartbeat |
  | `Health` | Health checks |
  | `Command` | Console commands |
- Times are date columns (switchyard-kit's `utc_datetime_immutable`, written and read in UTC), JSON in `json` columns. The tables are declared in `Execution\Doctrine\HeadwaySchema`; a change that converts rows is an `UpgradeStep` there.
- Symfony 8.2 moved the Scheduler into its own `SchedulerBundle` (pass at priority 8) and unwraps `RedispatchMessage` into a `TransportNamesStamp` in the transport; `DecorateSchedulesPass` runs at -16 so it comes after it in both 7.4 and 8.x. Tests run on both (`--prefer-lowest` gives 7.4.0).
- The scheduler worker only decides what is due: it sends a `RunJob` message, wrapped in Messenger's `RedispatchMessage`, to the job transport (`headway_jobs`). The job worker runs the work and records the execution. A message yielded by a schedule is handled inside the scheduler worker unless it is redispatched, since it carries a `ReceivedStamp` and Messenger routing does not apply.
- Host schedules are read by decorating their providers: the host's `#[AsCronTask]` and schedule providers are not changed.
- Heavy dependencies stay optional where the design allows it; adapters are registered only when their library is installed.
- Listeners and handlers stay thin. Logic lives in small services named after their intent. Constructor injection, `final` classes, `readonly` wherever possible.

## Suite conventions

- Everything Headway puts in the host is prefixed `headway`: services, parameters, routes (`headway_*`), tables (`headway_*`), transports, cache pools, commands (`headway:*`), translation domain `headway`.
- Back office under `/switchyard/headway/...`, pages extending switchyard-kit's `@SwitchyardKit/shell.html.twig`, drawn only with switchyard-ui components (`sy-*` classes, `sy_*` helpers). Check `../switchyard/docs/design/ui-catalog.html` and `suite-pages.html` before drawing a screen.
- Status tones: ok, running, waiting, warning, bad, neutral, info, off. Headway maps its statuses to tones, never to colours.
- Roles: `ROLE_HEADWAY_VIEWER`, `ROLE_HEADWAY_OPERATOR`, plus `ROLE_SWITCHYARD_ADMIN`.
- Shortcuts shown: `Ctrl K` (suite search), `/` (page filter). Never show `⌘`.
- Every visible string in English and French.

## Code style

- PHP 8.4. `declare(strict_types=1)`, constructor promotion, enums, `readonly`.
- Everything in English: code, config keys, translation keys, commits.
- No comments. PHPDoc only when it carries information PHP types cannot express: generics, array shapes, `@internal`.
- php-cs-fixer with the `@Symfony` rule set, PHPStan at level max.

## Tests

- Unit tests for code that carries logic (policies, missed-run detection, schedule wording, job ids). No tests for getters or trivial wiring.
- Functional tests through a test kernel for the scheduler integration and the screens.
- Layout: `tests/Unit`, `tests/Functional`, `tests/Fixtures`.
