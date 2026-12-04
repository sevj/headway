<?php

declare(strict_types=1);

namespace Headway\Dashboard;

use Headway\Dashboard\Home\HomeStatus;
use Headway\Execution\ExecutionStatus;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobLocks;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\TargetJob;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Execution\Trigger;
use Headway\Job\JobCatalog;
use Headway\Job\MissedRunPolicy;
use Headway\Job\OverlapPolicy;
use Headway\Job\Policies;
use Headway\Job\ScheduleExpression;
use Headway\Job\TargetRegistry;
use Headway\Schedule\Planner;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Scheduler\Trigger\CallbackMessageProvider;
use Twig\Environment;

/**
 * @internal
 */
final readonly class DashboardController
{
    public function __construct(
        private Board $board,
        private Access $access,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private FormGuard $guard,
        private JobCatalog $catalog,
        private Planner $planner,
        private MessageBusInterface $bus,
        private JobStateStoreInterface $states,
        private TargetJobStoreInterface $targetJobs,
        private TargetRegistry $targets,
        private HomeStatus $home,
        private JobGroups $groups,
        private string $environment = 'prod',
        private ?JobLocks $locks = null,
        private ?SuiteLinks $suite = null,
    ) {
    }

    #[Route('', name: 'headway_home', methods: ['GET'])]
    public function home(): Response
    {
        $this->access->require(Access::VIEW);

        return $this->render('home.html.twig', ['status' => $this->home->current()]);
    }

    #[Route('/jobs', name: 'headway_jobs', methods: ['GET'])]
    public function jobs(): Response
    {
        $this->access->require(Access::VIEW);

        $rows = $this->board->jobs();

        return $this->render('jobs.html.twig', ['rows' => $rows, 'groups' => $this->groups->of($rows), 'figures' => $this->board->figures(), 'can_admin' => $this->access->can(Access::ADMIN)]);
    }

    #[Route('/jobs/new', name: 'headway_job_new', methods: ['GET'])]
    public function newJob(Request $request): Response
    {
        $this->access->require(Access::ADMIN);

        return $this->render('job_new.html.twig', ['targets' => $this->targets->targets(), 'values' => $request->query->all(), 'error' => null]);
    }

    #[Route('/jobs/new', name: 'headway_job_create', methods: ['POST'])]
    public function createJob(Request $request): Response
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'headway_job_create');
        $values = $request->request->all();
        $parameters = [];
        foreach ((array) ($values['parameters'] ?? []) as $name => $value) {
            if (\is_string($name) && \is_string($value) && '' !== $value) {
                $parameters[$name] = $value;
            }
        }

        $error = 'job_new.error.target';
        try {
            if (null === $this->targets->find(self::text($values, 'target'))) {
                throw new \InvalidArgumentException();
            }
            $error = 'job_new.error.timezone';
            $timezone = self::text($values, 'timezone') ?: null;
            if (null !== $timezone) {
                new \DateTimeZone($timezone);
            }
            $error = 'job_new.error.schedule';
            $schedule = self::text($values, 'schedule');
            ScheduleExpression::recurring($schedule, new CallbackMessageProvider(static fn (): array => []), $timezone)->getTrigger()->getNextRunDate(new \DateTimeImmutable());
            $error = 'job_new.error.name';
            $maxDuration = self::text($values, 'max_duration');
            $job = new TargetJob(
                self::text($values, 'name'),
                self::text($values, 'target'),
                $schedule,
                $parameters,
                new Policies(
                    OverlapPolicy::from(self::text($values, 'overlap') ?: 'skip'),
                    MissedRunPolicy::from(self::text($values, 'missed') ?: 'skip'),
                    ctype_digit($maxDuration) ? (int) $maxDuration : null,
                    ctype_digit(self::text($values, 'jitter')) ? (int) self::text($values, 'jitter') : 0,
                    array_values(array_filter(array_map(trim(...), explode(',', self::text($values, 'environments'))))),
                ),
                $timezone,
                $this->access->operator(),
            );
        } catch (\Throwable) {
            return $this->render('job_new.html.twig', ['targets' => $this->targets->targets(), 'values' => $values, 'error' => $error], 422);
        }

        $this->targetJobs->saveTargetJob($job);

        return new RedirectResponse($this->urls->generate('headway_job', ['id' => $job->jobId()]));
    }

    #[Route('/jobs/{id}', name: 'headway_job', requirements: ['id' => '.+'], methods: ['GET'], priority: -1)]
    public function job(string $id): Response
    {
        $this->access->require(Access::VIEW);
        $job = $this->board->job($id) ?? throw new NotFoundHttpException(\sprintf('No job "%s".', $id));

        $this->suite?->preload($job['history']);

        return $this->render('job.html.twig', $job + ['can_operate' => $this->access->can(Access::OPERATE), 'can_admin' => $this->access->can(Access::ADMIN), 'environment' => $this->environment, 'lock' => $this->locks?->held($id)]);
    }

    #[Route('/jobs/{id}/run', name: 'headway_job_run', requirements: ['id' => '.+'], methods: ['POST'])]
    public function run(Request $request, string $id): RedirectResponse
    {
        $job = $this->operable($request, 'headway_job_run', $id);
        $this->bus->dispatch($this->planner->send($job, $this->board->now(), Trigger::Manual, $this->access->operator()));

        return $this->back($id, 'ran');
    }

    #[Route('/jobs/{id}/pause', name: 'headway_job_pause', requirements: ['id' => '.+'], methods: ['POST'])]
    public function pause(Request $request, string $id): RedirectResponse
    {
        $this->operable($request, 'headway_job_pause', $id);
        $this->states->pause($id, $this->access->operator());

        return $this->back($id, 'paused');
    }

    #[Route('/jobs/{id}/resume', name: 'headway_job_resume', requirements: ['id' => '.+'], methods: ['POST'])]
    public function resume(Request $request, string $id): RedirectResponse
    {
        $this->operable($request, 'headway_job_resume', $id);
        $this->states->resume($id);

        return $this->back($id, 'resumed');
    }

    #[Route('/jobs/{id}/unlock', name: 'headway_job_unlock', requirements: ['id' => '.+'], methods: ['POST'])]
    public function unlock(Request $request, string $id): RedirectResponse
    {
        $this->operable($request, 'headway_job_unlock', $id);

        return $this->back($id, true === $this->locks?->releaseByOperator($id, $this->access->operator()) ? 'unlocked' : 'not_locked');
    }

    #[Route('/jobs/{id}/delete', name: 'headway_job_delete', requirements: ['id' => '.+'], methods: ['POST'])]
    public function delete(Request $request, string $id): RedirectResponse
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'headway_job_delete', $id);
        if (!str_starts_with($id, TargetJob::ID_PREFIX) || !$this->targetJobs->deleteTargetJob(substr($id, \strlen(TargetJob::ID_PREFIX)))) {
            throw new NotFoundHttpException(\sprintf('No job created on a target is named "%s".', $id));
        }

        return new RedirectResponse($this->urls->generate('headway_jobs'));
    }

    #[Route('/executions', name: 'headway_executions', methods: ['GET'])]
    public function executions(Request $request): Response
    {
        $this->access->require(Access::VIEW);
        $status = ExecutionStatus::tryFrom($request->query->getString('status'));
        $job = $request->query->getString('job') ?: null;
        $all = $request->query->getBoolean('all');
        $days = max(1, min(30, $request->query->getInt('days', 1)));

        $page = $this->board->executionPage($status, $job, !$all, $days, $request->query->getInt('page', 1));

        $this->suite?->preload($page['items']);

        return $this->render('executions.html.twig', [
            'executions' => $page['items'],
            'page' => $page,
            'query' => array_filter(['days' => $days > 1 ? $days : null, 'status' => $status?->value, 'job' => $job, 'all' => $all ? 1 : null], static fn ($value): bool => null !== $value),
            'status' => $status,
            'job' => $job,
            'all' => $all,
            'days' => $days,
            'jobs' => $jobs = $this->catalog->jobs(),
            'labels' => array_column(array_map(static fn ($candidate): array => [$candidate->id, $candidate->label], $jobs), 1, 0),
            'statuses' => ExecutionStatus::cases(),
        ]);
    }

    #[Route('/executions/{id}', name: 'headway_execution', methods: ['GET'])]
    public function execution(string $id): Response
    {
        $this->access->require(Access::VIEW);
        $execution = $this->board->execution($id) ?? throw new NotFoundHttpException(\sprintf('No execution "%s".', $id));

        return $this->render('execution.html.twig', ['execution' => $execution, 'job' => $this->catalog->find($execution->jobId), 'can_operate' => $this->access->can(Access::OPERATE)]);
    }

    #[Route('/executions/{id}/cancel', name: 'headway_execution_cancel', methods: ['POST'])]
    public function cancel(Request $request, string $id, ExecutionStoreInterface $executions): RedirectResponse
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, 'headway_execution_cancel', $id);
        $executions->cancelByOperator($id, $this->access->operator());

        return new RedirectResponse($this->urls->generate('headway_execution', ['id' => $id]));
    }

    #[Route('/today', name: 'headway_today', methods: ['GET'])]
    public function today(Request $request): Response
    {
        $this->access->require(Access::VIEW);
        $offset = max(-1, min(1, $request->query->getInt('day')));

        return $this->render('today.html.twig', $this->board->day($offset) + ['offset' => $offset]);
    }

    /**
     * The health page moved to Headway's block of the suite's general page.
     */
    #[Route('/health', name: 'headway_health', methods: ['GET'])]
    public function health(): RedirectResponse
    {
        return new RedirectResponse(SuiteHealth::url($this->urls), 301);
    }

    private function operable(Request $request, string $action, string $id): \Headway\Job\Job
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, $action, $id);

        return $this->catalog->find($id) ?? throw new NotFoundHttpException(\sprintf('No job "%s".', $id));
    }

    private function back(string $id, string $done): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('headway_job', ['id' => $id, 'done' => $done]));
    }

    /**
     * @param array<mixed> $values
     */
    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return \is_string($value) ? trim($value) : '';
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = 200): Response
    {
        return new Response($this->twig->render('@Headway/'.$template, $context), $status);
    }
}
