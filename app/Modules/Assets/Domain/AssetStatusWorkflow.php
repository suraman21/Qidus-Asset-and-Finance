<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

use RuntimeException;
use Symfony\Component\Workflow\DefinitionBuilder;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

/**
 * Controlled fixed-asset lifecycle state machine backed by symfony/workflow (7.4 LTS).
 */
final class AssetStatusWorkflow
{
    public const string STATUS_IN_SERVICE = 'in_service';
    public const string STATUS_UNDER_REPAIR = 'under_repair';
    public const string STATUS_MISSING = 'missing';
    public const string STATUS_RETIRED = 'retired';
    public const string STATUS_DISPOSED = 'disposed';

    public const array STATUSES = [
        self::STATUS_IN_SERVICE,
        self::STATUS_UNDER_REPAIR,
        self::STATUS_MISSING,
        self::STATUS_RETIRED,
        self::STATUS_DISPOSED,
    ];

    /** @var array<string, array{label:string, tone:string}> */
    public const array STATUS_META = [
        self::STATUS_IN_SERVICE => ['label' => 'In service', 'tone' => 'ok'],
        self::STATUS_UNDER_REPAIR => ['label' => 'Under repair', 'tone' => 'warn'],
        self::STATUS_MISSING => ['label' => 'Missing', 'tone' => 'danger'],
        self::STATUS_RETIRED => ['label' => 'Retired', 'tone' => 'muted'],
        self::STATUS_DISPOSED => ['label' => 'Disposed', 'tone' => 'muted'],
    ];

    /** @var array<string, array{label:string, target:string, requires_note:bool, event_type:string, tone:string}> */
    public const array TRANSITION_META = [
        'mark_under_repair' => [
            'label' => 'Mark under repair',
            'target' => self::STATUS_UNDER_REPAIR,
            'requires_note' => true,
            'event_type' => 'repair',
            'tone' => 'warn',
        ],
        'return_to_service' => [
            'label' => 'Return to service',
            'target' => self::STATUS_IN_SERVICE,
            'requires_note' => false,
            'event_type' => 'service',
            'tone' => 'ok',
        ],
        'report_missing' => [
            'label' => 'Report missing',
            'target' => self::STATUS_MISSING,
            'requires_note' => true,
            'event_type' => 'update',
            'tone' => 'danger',
        ],
        'mark_found' => [
            'label' => 'Mark found (in service)',
            'target' => self::STATUS_IN_SERVICE,
            'requires_note' => false,
            'event_type' => 'update',
            'tone' => 'ok',
        ],
        'retire' => [
            'label' => 'Retire from service',
            'target' => self::STATUS_RETIRED,
            'requires_note' => true,
            'event_type' => 'retire',
            'tone' => 'muted',
        ],
        'dispose' => [
            'label' => 'Mark disposed',
            'target' => self::STATUS_DISPOSED,
            'requires_note' => true,
            'event_type' => 'disposal',
            'tone' => 'danger',
        ],
    ];

    private static ?StateMachine $machine = null;

    public static function machine(): StateMachine
    {
        if (self::$machine !== null) {
            return self::$machine;
        }

        $definition = (new DefinitionBuilder())
            ->addPlaces(self::STATUSES)
            ->setInitialPlaces(self::STATUS_IN_SERVICE)
            ->addTransition(new Transition('mark_under_repair', self::STATUS_IN_SERVICE, self::STATUS_UNDER_REPAIR))
            ->addTransition(new Transition('return_to_service', self::STATUS_UNDER_REPAIR, self::STATUS_IN_SERVICE))
            // Symfony StateMachine requires a single input place per Transition (multiple sources share the name).
            ->addTransition(new Transition('report_missing', self::STATUS_IN_SERVICE, self::STATUS_MISSING))
            ->addTransition(new Transition('report_missing', self::STATUS_UNDER_REPAIR, self::STATUS_MISSING))
            ->addTransition(new Transition('mark_found', self::STATUS_MISSING, self::STATUS_IN_SERVICE))
            ->addTransition(new Transition('retire', self::STATUS_IN_SERVICE, self::STATUS_RETIRED))
            ->addTransition(new Transition('retire', self::STATUS_UNDER_REPAIR, self::STATUS_RETIRED))
            ->addTransition(new Transition('retire', self::STATUS_MISSING, self::STATUS_RETIRED))
            ->addTransition(new Transition('dispose', self::STATUS_RETIRED, self::STATUS_DISPOSED))
            ->build();

        self::$machine = new StateMachine(
            $definition,
            new MethodMarkingStore(true, 'status'),
            null,
            'fixed_asset_lifecycle',
        );
        return self::$machine;
    }

    public static function canTransition(string $currentStatus, string $transition): bool
    {
        if (!in_array($currentStatus, self::STATUSES, true) || !isset(self::TRANSITION_META[$transition])) {
            return false;
        }
        return self::machine()->can(self::subject($currentStatus), $transition);
    }

    /** Applies a validated transition and returns the resulting status. */
    public static function apply(string $currentStatus, string $transition): string
    {
        if (!self::canTransition($currentStatus, $transition)) {
            throw new RuntimeException(sprintf(
                'Transition "%s" is not permitted from status "%s".',
                $transition,
                $currentStatus,
            ));
        }
        $subject = self::subject($currentStatus);
        self::machine()->apply($subject, $transition);
        return $subject->getStatus();
    }

    /**
     * @return list<array{name:string, label:string, target:string, requires_note:bool, event_type:string, tone:string}>
     */
    public static function allowedTransitions(string $currentStatus): array
    {
        if (!in_array($currentStatus, self::STATUSES, true)) {
            return [];
        }
        $subject = self::subject($currentStatus);
        $out = [];
        foreach (self::machine()->getEnabledTransitions($subject) as $transition) {
            $name = $transition->getName();
            if (isset(self::TRANSITION_META[$name])) {
                $out[] = ['name' => $name, ...self::TRANSITION_META[$name]];
            }
        }
        return $out;
    }

    /** @return array{label:string, tone:string} */
    public static function meta(string $status): array
    {
        return self::STATUS_META[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'tone' => 'muted'];
    }

    private static function subject(string $status): object
    {
        return new class ($status) {
            public function __construct(private string $status)
            {
            }

            public function getStatus(): string
            {
                return $this->status;
            }

            public function setStatus(string $status): void
            {
                $this->status = $status;
            }
        };
    }
}
