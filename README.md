# Headway

Headway is a Symfony bundle that keeps the timetable of an application: it runs its recurring jobs on
[Symfony Scheduler](https://symfony.com/doc/current/scheduler.html), records every execution, warns
when a run fails, is missed or lasts too long, and lets an operator run or pause a job from a back
office.

It is the scheduler of the [Switchyard](https://github.com/sevj/switchyard) suite, next to
[Fluxx](https://github.com/sevj/fluxx) (workflows) and [Tollbooth](https://github.com/sevj/tollbooth)
(APIs). It installs alone; with the other products installed, its screens join the suite's back
office and it runs their maintenance tasks.

Requires PHP 8.4 and Symfony 7.4 or 8.x.

**Status: in development.** Nothing is usable yet. The design is in
[docs/design/headway.md](https://github.com/sevj/switchyard/blob/main/docs/design/headway.md) of the
Switchyard repository.

## What it will do

- Pick up the jobs the application already declares with `#[AsCronTask]`, `#[AsPeriodicTask]` or its
  own schedule provider, without changing them.
- Run the suite's maintenance tasks (Fluxx's pruning and recaps, for instance) without any crontab.
- Let operators schedule what the application exposes as safe to schedule, such as Fluxx workflows.
- Record every run: scheduled time, start, end, status, output, error, and what it started.
- Apply a policy per job for overlapping runs, missed runs, maximum duration and timezone.
- Show the jobs, their history and the day's timeline, with health checks and alerts.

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

## Configuration

```yaml
headway:
    transport: headway_jobs   # the Messenger transport that receives the jobs
    timezone: Europe/Paris    # default timezone of the jobs that declare none
```

## Versioning

Headway follows [Semantic Versioning](https://semver.org/). The public API is made of the attributes,
interfaces and value objects meant for host code, the `headway.*` configuration keys, the console
command names and options, and the database schema (every change comes with its SQL in the
changelog). Everything else is internal and marked `@internal`. While the version is `0.x`, a minor
release may break the public API; the changelog then says so under *Upgrade notes*.

## License

MIT, see [LICENSE](LICENSE).
