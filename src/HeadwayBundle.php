<?php

declare(strict_types=1);

namespace Headway;

use Headway\Command\DetectCommand;
use Headway\Command\HealthCommand;
use Headway\Command\ListCommand;
use Headway\Command\NextCommand;
use Headway\Command\PauseCommand;
use Headway\Command\PruneCommand;
use Headway\Command\ResumeCommand;
use Headway\Command\RunCommand;
use Headway\Command\ScheduleCommand;
use Headway\Command\SetupCommand;
use Headway\Command\TargetsCommand;
use Headway\Command\UnscheduleCommand;
use Headway\Dashboard\Access;
use Headway\Dashboard\AccessVoter;
use Headway\Dashboard\Board;
use Headway\Dashboard\DashboardController;
use Headway\Dashboard\HeadwayReferenceResolver;
use Headway\Dashboard\Home\HomeStatus;
use Headway\Dashboard\JobGroups;
use Headway\Dashboard\Mcp\ListExecutionsTool;
use Headway\Dashboard\Mcp\ListJobsTool;
use Headway\Dashboard\Suite\HeadwayActivity;
use Headway\Dashboard\Suite\HeadwayAlertTypes;
use Headway\Dashboard\Suite\HeadwayDigestSections;
use Headway\Dashboard\Suite\HeadwayHealth;
use Headway\Dashboard\Suite\HeadwayHealthDetails;
use Headway\Dashboard\Suite\HeadwayLinks;
use Headway\Dashboard\Suite\HeadwayNavigation;
use Headway\Dashboard\Suite\HeadwayProduct;
use Headway\Dashboard\Suite\HeadwaySearch;
use Headway\Dashboard\Suite\HeadwaySummary;
use Headway\Dashboard\SuiteLinks;
use Headway\Dashboard\SuiteLinksExtension;
use Headway\Execution\Detector;
use Headway\Execution\Doctrine\DoctrineStorage;
use Headway\Execution\Doctrine\HeadwaySchema;
use Headway\Execution\ExecutionReader;
use Headway\Execution\ExecutionStoreInterface;
use Headway\Execution\JobLocks;
use Headway\Execution\JobLockStoreInterface;
use Headway\Execution\JobStateStoreInterface;
use Headway\Execution\SignallingExecutionStore;
use Headway\Execution\TargetFinishedListener;
use Headway\Execution\TargetJobStoreInterface;
use Headway\Health\HealthChecks;
use Headway\Job\HostCommandTargets;
use Headway\Job\JobCatalog;
use Headway\Job\JobDescriber;
use Headway\Job\MissedRunPolicy;
use Headway\Job\OverlapPolicy;
use Headway\Job\Policies;
use Headway\Job\PolicyResolver;
use Headway\Job\TargetRegistry;
use Headway\Runtime\ExecutionCause;
use Headway\Runtime\ExecutionInProgress;
use Headway\Runtime\ExecutionOriginCause;
use Headway\Runtime\MessageRunner;
use Headway\Runtime\RunJob;
use Headway\Runtime\RunJobHandler;
use Headway\Runtime\WorkerRegistration;
use Headway\Schedule\DecorateSchedulesPass;
use Headway\Schedule\HeadwaySchedule;
use Headway\Schedule\HeartbeatListener;
use Headway\Schedule\Planner;
use Headway\Schedule\SchedulableCommandsPass;
use Switchyard\Contracts\Correlation\CurrentCauseProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Link\CurrentOriginProviderInterface;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Schedule\RecurringTaskProviderInterface;
use Switchyard\Contracts\Schedule\SchedulableTargetProviderInterface;
use Switchyard\Contracts\Schedule\TargetFinished;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Switchyard\Kit\Link\LinkCauseResolverInterface;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * @phpstan-type PolicyConfig array{overlap: ?string, missed: ?string, max_duration: ?int, jitter: ?int, environments: list<string>}
 * @phpstan-type HeadwayConfig array{
 *     transport: string,
 *     connection: string,
 *     table_prefix: string,
 *     host_schedules: list<string>,
 *     state_pool: string,
 *     lock_factory: ?string,
 *     missed_run_grace: int,
 *     output_lines: int,
 *     retention: array{executions: int, failures: int},
 *     defaults: array{overlap: string, missed: string, max_duration: ?int, jitter: int},
 *     job_ids: array<string, string>,
 *     jobs: array<string, PolicyConfig>,
 *     product_tasks: array<string, array{enabled: ?bool, schedule: ?string}>,
 *     schedule: array<string, array{target: string, schedule: string, parameters: array<string, string|int|bool|null>, timezone: ?string, overlap: ?string, missed: ?string, max_duration: ?int, jitter: ?int, environments: list<string>}>,
 * }
 */
final class HeadwayBundle extends AbstractBundle
{
    public const string PRODUCT_SCHEDULE = 'headway';
    private const string DASHBOARD = 'headway.dashboard_available';
    private const string SECURITY = 'headway.security_available';

    protected string $extensionAlias = 'headway';

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new DecorateSchedulesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -16);
        $container->addCompilerPass(new SchedulableCommandsPass());
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $dashboard = $builder->hasExtension('twig') && $builder->hasExtension('switchyard_ui') && interface_exists(ProductInterface::class);
        $builder->setParameter(self::DASHBOARD, $dashboard);
        $builder->setParameter(self::SECURITY, class_exists(Voter::class) && $builder->hasExtension('security'));
        if (!$dashboard) {
            return;
        }

        $builder->prependExtensionConfig('twig', ['paths' => [__DIR__.'/Dashboard/Resources/views' => 'Headway']]);
        $builder->prependExtensionConfig('framework', ['translator' => ['paths' => [__DIR__.'/Dashboard/Resources/translations']]]);
        $builder->prependExtensionConfig('switchyard_ui', [
            'route_prefixes' => ['headway_'],
            'asset_packages' => ['headway' => __DIR__.'/Dashboard/Resources/public'],
        ]);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $overlaps = array_map(static fn (OverlapPolicy $policy): string => $policy->value, OverlapPolicy::cases());
        $missed = array_map(static fn (MissedRunPolicy $policy): string => $policy->value, MissedRunPolicy::cases());

        $definition->rootNode()
            ->children()
                ->scalarNode('transport')
                    ->info('Messenger transport the scheduler worker sends the jobs to. A task that names its own transports keeps them.')
                    ->defaultValue('headway_jobs')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('connection')
                    ->info('Doctrine DBAL connection name ("default"…) or service id that holds the Headway tables.')
                    ->defaultValue('default')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('table_prefix')->defaultValue('headway_')->end()
                ->arrayNode('host_schedules')
                    ->info('Symfony schedules Headway takes over, by name. Empty takes every schedule.')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->scalarNode('state_pool')
                    ->info('Cache pool that keeps where each schedule stopped, so a restarted worker sees the runs it missed. Share it between servers.')
                    ->defaultValue('cache.app')
                ->end()
                ->scalarNode('lock_factory')
                    ->info('Lock factory service that keeps one scheduler worker at a time and prevents overlapping runs. Null turns locking off.')
                    ->defaultValue('lock.factory')
                ->end()
                ->integerNode('missed_run_grace')
                    ->info('Seconds after which a run that did not start counts as missed.')
                    ->defaultValue(120)
                    ->min(1)
                ->end()
                ->integerNode('output_lines')->defaultValue(50)->min(0)->end()
                ->arrayNode('retention')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('executions')->info('Days an execution is kept.')->defaultValue(30)->min(1)->end()
                        ->integerNode('failures')->info('Days a failed or missed execution is kept.')->defaultValue(90)->min(1)->end()
                    ->end()
                ->end()
                ->arrayNode('defaults')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('overlap')->values($overlaps)->defaultValue(OverlapPolicy::Skip->value)->end()
                        ->enumNode('missed')->values($missed)->defaultValue(MissedRunPolicy::RunOnce->value)->end()
                        ->integerNode('max_duration')->info('Seconds; a run past it is flagged too long.')->defaultNull()->min(1)->end()
                        ->integerNode('jitter')->info('Seconds; each run starts after a random delay up to this.')->defaultValue(0)->min(0)->end()
                    ->end()
                ->end()
                ->arrayNode('job_ids')
                    ->info('Ids the application pins, keyed by the id Headway gives ("command:app:import --source=erp": nightly_import), so a job keeps its history when its arguments change.')
                    ->useAttributeAsKey('id')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('product_tasks')
                    ->info('Turn on or off, or reschedule, the maintenance tasks of the installed products, keyed by task id ("fluxx.prune_runs").')
                    ->useAttributeAsKey('id')
                    ->arrayPrototype()
                        ->children()
                            ->booleanNode('enabled')->defaultNull()->end()
                            ->scalarNode('schedule')->info('A cron expression or an interval.')->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('schedule')
                    ->info('Schedulable targets the application schedules in its configuration, keyed by job name: a Fluxx workflow, a command ("fluxx.workflow.wholesale_stock_sync"; see headway:targets). Read-only in the screens; the job id is "config:<name>".')
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $jobs): bool => [] !== array_filter(array_keys($jobs), static fn (int|string $name): bool => 1 !== preg_match('/^[a-z0-9][a-z0-9_.-]{0,99}$/', (string) $name)))
                        ->thenInvalid('A job name is lower-case letters, digits, "_", "." and "-": %s')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('schedule')->info('A cron expression or an interval ("10 minutes").')->isRequired()->cannotBeEmpty()->end()
                            ->arrayNode('parameters')
                                ->useAttributeAsKey('name')
                                ->scalarPrototype()->end()
                            ->end()
                            ->scalarNode('timezone')->defaultNull()->end()
                            ->enumNode('overlap')->values($overlaps)->defaultNull()->end()
                            ->enumNode('missed')->values($missed)->defaultNull()->end()
                            ->integerNode('max_duration')->defaultNull()->min(1)->end()
                            ->integerNode('jitter')->defaultNull()->min(0)->end()
                            ->arrayNode('environments')
                                ->info('The kernel environments the job runs in; empty for every one.')
                                ->scalarPrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('jobs')
                    ->info('Policies of single jobs, keyed by job id (see headway:list).')
                    ->useAttributeAsKey('id')
                    ->arrayPrototype()
                        ->children()
                            ->enumNode('overlap')->values($overlaps)->defaultNull()->end()
                            ->enumNode('missed')->values($missed)->defaultNull()->end()
                            ->integerNode('max_duration')->defaultNull()->min(1)->end()
                            ->integerNode('jitter')->defaultNull()->min(0)->end()
                            ->arrayNode('environments')
                                ->info('The kernel environments the job runs in; empty for every one.')
                                ->scalarPrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param HeadwayConfig $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('headway.transport', $config['transport'])
            ->set('headway.host_schedules', [] === $config['host_schedules'] ? 'all' : $config['host_schedules'])
            ->set('headway.product_schedule', self::PRODUCT_SCHEDULE);

        $connection = $config['connection'];
        $services = $container->services();

        $builder->registerForAutoconfiguration(RecurringTaskProviderInterface::class)->addTag('switchyard.recurring_task_provider');
        $builder->registerForAutoconfiguration(SchedulableTargetProviderInterface::class)->addTag('switchyard.schedulable_target_provider');
        $builder->registerForAutoconfiguration(ObjectReferenceResolverInterface::class)->addTag('switchyard.reference_resolver');
        $services->set(TargetRegistry::class)->args([tagged_iterator('switchyard.schedulable_target_provider')]);

        $services->alias('headway.state_pool', $config['state_pool']);
        if (null !== $config['lock_factory']) {
            $services->alias('headway.lock_factory', $config['lock_factory']);
        }

        // A job the configuration schedules carries its policies with it; they join the per-job policies.
        $configJobs = [];
        foreach ($config['schedule'] as $name => $job) {
            $configJobs[$name] = ['target' => $job['target'], 'schedule' => $job['schedule'], 'parameters' => $job['parameters'], 'timezone' => $job['timezone']];
            $config['jobs'][HeadwaySchedule::CONFIG_PREFIX.$name] = array_merge(
                $config['jobs'][HeadwaySchedule::CONFIG_PREFIX.$name] ?? [],
                array_filter(array_intersect_key($job, array_flip(['overlap', 'missed', 'max_duration', 'jitter', 'environments'])), static fn (mixed $value): bool => null !== $value && [] !== $value),
            );
        }
        $container->parameters()->set('headway.config_targets', array_map(static fn (array $job): string => $job['target'], $configJobs));

        $services->set(JobDescriber::class)->args([self::PRODUCT_SCHEDULE, $config['job_ids']]);
        $services->set(PolicyResolver::class)->args([
            inline_service(Policies::class)->args([
                OverlapPolicy::from($config['defaults']['overlap']),
                MissedRunPolicy::from($config['defaults']['missed']),
                $config['defaults']['max_duration'],
                $config['defaults']['jitter'],
            ]),
            array_map(static fn (array $policy): array => array_filter($policy, static fn (mixed $value): bool => null !== $value && [] !== $value), $config['jobs']),
            service(DoctrineStorage::class),
        ]);

        $services->set(HeadwaySchema::class)
            ->args([
                service(str_contains($connection, '.') ? $connection : 'doctrine.dbal.'.$connection.'_connection'),
                $config['table_prefix'],
            ])
            ->tag('switchyard.schema');
        $services->set(DoctrineStorage::class)->args([
            service(str_contains($connection, '.') ? $connection : 'doctrine.dbal.'.$connection.'_connection'),
            service('clock'),
            $config['table_prefix'],
            service(HeadwaySchema::class),
        ])->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(ExecutionStoreInterface::class, DoctrineStorage::class);
        $services->alias(JobStateStoreInterface::class, DoctrineStorage::class);
        $services->alias(TargetJobStoreInterface::class, DoctrineStorage::class);
        $services->alias(JobLockStoreInterface::class, DoctrineStorage::class);
        // One run of a job at a time, through a lock that names its execution and its worker, taken back when that worker is gone.
        $services->set(JobLocks::class)->args([service(JobLockStoreInterface::class), service(ExecutionStoreInterface::class), service('clock')]);
        $services->set(WorkerRegistration::class)->args([service(JobLockStoreInterface::class)])
            ->tag('kernel.event_listener', ['event' => WorkerStartedEvent::class]);
        if (interface_exists(AlertTypeProviderInterface::class)) {
            // Failed, missed and too long runs as signals for Flagman, whoever records them.
            $services->set(SignallingExecutionStore::class)
                ->decorate(ExecutionStoreInterface::class)
                ->args([service('.inner'), service('event_dispatcher'), service(JobCatalog::class)]);
            $services->set(HeadwayAlertTypes::class)->args([service(JobCatalog::class)])->tag('switchyard.alert_type_provider');
        }

        $services->set(JobCatalog::class)->args([null, [], service(JobDescriber::class)])->tag('kernel.reset', ['method' => 'reset']);
        $services->set(ExecutionReader::class)->args([service(ExecutionStoreInterface::class)])->tag('kernel.reset', ['method' => 'reset']);

        $services->set(Planner::class)->args([
            service(ExecutionStoreInterface::class),
            service(JobStateStoreInterface::class),
            service(PolicyResolver::class),
            service('clock'),
            param('headway.transport'),
            $config['missed_run_grace'],
            service(RunJobHandler::class),
        ]);

        $services->set('headway.schedule_provider', HeadwaySchedule::class)
            ->args([
                tagged_iterator('switchyard.recurring_task_provider'),
                array_map(static fn (array $task): array => array_filter($task, static fn (mixed $value): bool => null !== $value), $config['product_tasks']),
                service(TargetJobStoreInterface::class),
                $configJobs,
            ])
            ->tag('scheduler.schedule_provider', ['name' => self::PRODUCT_SCHEDULE]);

        $services->set(HeartbeatListener::class)
            ->args([service(JobStateStoreInterface::class), service('clock'), [], 10, tagged_iterator('headway.refreshable_schedule')])
            ->tag('kernel.event_listener', ['event' => WorkerRunningEvent::class]);

        $services->set(HostCommandTargets::class)->args([[]])->tag('switchyard.schedulable_target_provider');
        $services->set(MessageRunner::class)->args([service('messenger.default_bus'), service(TargetRegistry::class), $config['output_lines'], service(HostCommandTargets::class)]);
        $services->set(RunJobHandler::class)
            ->args([
                service(JobCatalog::class),
                service(ExecutionStoreInterface::class),
                service(JobStateStoreInterface::class),
                service(PolicyResolver::class),
                service(MessageRunner::class),
                service('messenger.default_bus'),
                service('headway.lock_factory')->nullOnInvalid(),
                param('headway.transport'),
            ])
            ->arg('$inProgress', service(ExecutionInProgress::class))
            ->arg('$jobLocks', service(JobLocks::class))
            ->tag('messenger.message_handler', ['handles' => RunJob::class]);
        $services->set(ExecutionInProgress::class)->tag('kernel.reset', ['method' => 'reset']);
        if (interface_exists(CurrentCauseProviderInterface::class)) {
            // With the declared end of the execution's job when the contracts know it: its sends count on that link.
            $services->set(ExecutionCause::class, interface_exists(CurrentOriginProviderInterface::class) ? ExecutionOriginCause::class : ExecutionCause::class)
                ->args([service(ExecutionInProgress::class)])->tag('switchyard.cause_provider');
        }

        $services->set(Detector::class)->args([
            service(ExecutionStoreInterface::class),
            service(PolicyResolver::class),
            service('clock'),
            $config['missed_run_grace'],
            service(TargetRegistry::class),
            service(JobLocks::class),
        ]);
        if (class_exists(TargetFinished::class)) {
            $services->set(TargetFinishedListener::class)->args([service(Detector::class)])
                ->tag('kernel.event_listener', ['event' => TargetFinished::class]);
        }
        $services->set(HealthChecks::class)->args([
            service(JobCatalog::class),
            service(ExecutionStoreInterface::class),
            service(JobStateStoreInterface::class),
            service('clock'),
            $config['missed_run_grace'],
            90,
            7,
            service('headway.state_pool'),
            service('headway.lock_factory')->nullOnInvalid(),
        ]);

        if (true === $builder->getParameter(self::DASHBOARD)) {
            $this->loadDashboard($container, $builder);
        }

        $services->set(SetupCommand::class)->args([service(DoctrineStorage::class)])->tag('console.command');
        $services->set(ListCommand::class)->args([service(JobCatalog::class), service(ExecutionStoreInterface::class), service(JobStateStoreInterface::class), service('clock')])->tag('console.command');
        $services->set(RunCommand::class)->args([service(JobCatalog::class), service(Planner::class), service('messenger.default_bus'), service('clock')])->tag('console.command');
        $services->set(PauseCommand::class)->args([service(JobCatalog::class), service(JobStateStoreInterface::class)])->tag('console.command');
        $services->set(ResumeCommand::class)->args([service(JobStateStoreInterface::class)])->tag('console.command');
        $services->set(NextCommand::class)->args([service(JobCatalog::class), service('clock')])->tag('console.command');
        $services->set(DetectCommand::class)->args([service(Detector::class)])->tag('console.command');
        $services->set(PruneCommand::class)->args([service(ExecutionStoreInterface::class), service('clock'), $config['retention']['executions'], $config['retention']['failures']])->tag('console.command');
        $services->set(HealthCommand::class)->args([service(HealthChecks::class)])->tag('console.command');
        $services->set(TargetsCommand::class)->args([service(TargetRegistry::class)])->tag('console.command');
        $services->set(ScheduleCommand::class)->args([service(TargetRegistry::class), service(TargetJobStoreInterface::class), service('clock')])->tag('console.command');
        $services->set(UnscheduleCommand::class)->args([service(TargetJobStoreInterface::class)])->tag('console.command');
    }

    private function loadDashboard(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->set(Access::class)->args([service('security.authorization_checker')->nullOnInvalid(), service('security.token_storage')->nullOnInvalid()]);
        $services->set(Board::class)->args([
            service(JobCatalog::class),
            service(ExecutionStoreInterface::class),
            service(JobStateStoreInterface::class),
            service(PolicyResolver::class),
            service('clock'),
            service(TargetJobStoreInterface::class),
            service(TargetRegistry::class),
            service(ExecutionReader::class),
        ]);
        $services->set(HomeStatus::class)->args([
            service(Board::class),
            service(ExecutionStoreInterface::class),
            service(HealthChecks::class),
            service('translator'),
            service('router'),
        ]);
        $services->set(DashboardController::class)
            ->public()
            ->args([
                service(Board::class),
                service(Access::class),
                service('twig'),
                service('router'),
                service(FormGuard::class),
                service(JobCatalog::class),
                service(Planner::class),
                service('messenger.default_bus'),
                service(JobStateStoreInterface::class),
                service(TargetJobStoreInterface::class),
                service(TargetRegistry::class),
                service(HomeStatus::class),
                service(JobGroups::class),
                '%kernel.environment%',
                service(JobLocks::class),
                service(SuiteLinks::class),
            ])
            ->tag('controller.service_arguments');
        $services->set(JobGroups::class)->args([service(SuiteLinks::class)]);
        $services->set(HeadwayProduct::class)->tag('switchyard.product');
        $services->set(SuiteLinks::class)->args([
            tagged_iterator('switchyard.product'),
            tagged_iterator('switchyard.reference_resolver'),
            service(TargetJobStoreInterface::class),
            service('router'),
            param('headway.config_targets'),
        ]);
        $services->set(SuiteLinksExtension::class)->args([service(SuiteLinks::class)])->tag('twig.extension');
        if (interface_exists(LinkProviderInterface::class) && interface_exists(LinkCauseResolverInterface::class)) {
            $services->set(HeadwayLinks::class)
                ->args([
                    service(JobCatalog::class),
                    service(TargetJobStoreInterface::class),
                    service(HostCommandTargets::class),
                    service(ExecutionStoreInterface::class),
                    service(ExecutionReader::class),
                    param('headway.config_targets'),
                    service('logger')->nullOnInvalid(),
                ])
                ->tag('switchyard.link_provider')
                ->tag('switchyard.link_activity_provider')
                ->tag('switchyard.link_origin_provider')
                ->tag('switchyard.link_cause_resolver');
        }
        $services->set(HeadwayReferenceResolver::class)
            ->args([service(ExecutionReader::class), service(JobCatalog::class), service('router')])
            ->tag('switchyard.reference_resolver');
        if (interface_exists(HealthCheckProviderInterface::class)) {
            $services->set(HeadwayHealth::class)->args([service(HealthChecks::class), service('translator'), service('router')])->tag('switchyard.health')->tag('kernel.reset', ['method' => 'reset']);
            $services->set(HeadwaySummary::class)->args([service(Board::class), service('translator'), service('router')])->tag('switchyard.summary');
            $services->set(HeadwayActivity::class)->args([service(Board::class), service(JobCatalog::class), service('translator'), service('router')])->tag('switchyard.activity');
            $services->set(HeadwaySearch::class)->args([service(Board::class), service(Access::class), service('translator'), service('router')])->tag('switchyard.search');
        }
        // Headway's section of the suite's digests (Flagman), with switchyard-contracts 1.8.
        if (interface_exists(DigestSectionProviderInterface::class)) {
            $services->set(HeadwayDigestSections::class)->args([service(ExecutionStoreInterface::class), service(JobCatalog::class), service('translator'), service('router')])->tag('switchyard.digest_section_provider');
        }
        // Headway's block of the suite's general page, where its health page went.
        if (interface_exists(ProductHealthDetailsProviderInterface::class)) {
            $services->set(HeadwayHealthDetails::class)->args([service(Board::class), service('translator')])->tag('switchyard.health_details');
        }
        $services->set(HeadwayNavigation::class)->args([service(Board::class)])->tag('switchyard.navigation');

        // Agents read the jobs and their runs through the suite's MCP server (switchyard-kit 1.10): the tools link to
        // these screens.
        if (interface_exists(AgentToolInterface::class)) {
            $services->set(ListJobsTool::class)->args([service(Board::class), service('router')])->tag('switchyard.agent_tool');
            $services->set(ListExecutionsTool::class)->args([service(ExecutionStoreInterface::class), service('router')])->tag('switchyard.agent_tool');
        }

        if (true === $builder->getParameter(self::SECURITY)) {
            $services->set(AccessVoter::class)->args([service('security.access.decision_manager')])->tag('security.voter');
        }
    }
}
