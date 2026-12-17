<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

use RuntimeException;
use Symfony\Component\Workflow\DefinitionBuilder;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

/**
 * Controlled maintenance and repair request workflow (PRD AST-04) backed by symfony/workflow.
 */
final class MaintenanceWorkflow
{
    public const string STATUS_REPORTED = 'reported';
    public const string STATUS_APPROVED = 'approved';
    public const string STATUS_IN_PROGRESS = 'in_progress';
    public const string STATUS_WAITING_FOR_PARTS = 'waiting_for_parts';
    public const string STATUS_COMPLETED = 'completed';
    public const string STATUS_CANCELLED = 'cancelled';

    public const array STATUSES = [
        self::STATUS_REPORTED,
        self::STATUS_APPROVED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_WAITING_FOR_PARTS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const array OPEN_STATUSES = [
        self::STATUS_REPORTED,
        self::STATUS_APPROVED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_WAITING_FOR_PARTS,
    ];

    public const array PRIORITIES = ['low', 'medium', 'high', 'critical'];

    public const array CONDITIONS = ['New', 'Good', 'Fair', 'Worn', 'Damaged'];

    /** @var array<string, array{label:string, tone:string}> */
    public const array STATUS_META = [
        self::STATUS_REPORTED => ['label' => 'Reported', 'tone' => 'info'],
        self::STATUS_APPROVED => ['label' => 'Approved', 'tone' => 'info'],
        self::STATUS_IN_PROGRESS => ['label' => 'In progress', 'tone' => 'warn'],
        self::STATUS_WAITING_FOR_PARTS => ['label' => 'Waiting for parts', 'tone' => 'warn'],
        self::STATUS_COMPLETED => ['label' => 'Completed', 'tone' => 'ok'],
        self::STATUS_CANCELLED => ['label' => 'Cancelled', 'tone' => 'muted'],
    ];

    /** @var array<string, array{label:string, tone:string}> */
    public const array PRIORITY_META = [
        'low' => ['label' => 'Low', 'tone' => 'muted'],
        'medium' => ['label' => 'Medium', 'tone' => 'info'],
        'high' => ['label' => 'High', 'tone' => 'warn'],
        'critical' => ['label' => 'Critical', 'tone' => 'danger'],
    ];

    /** @var array<string, array{label:string, target:string, requires_note:bool, tone:string}> */
    public const array TRANSITION_META = [
        'approve' => [
            'label' => 'Approve work',
            'target' => self::STATUS_APPROVED,
            'requires_note' => false,
            'tone' => 'info',
        ],
        'start_work' => [
            'label' => 'Start work',
            'target' => self::STATUS_IN_PROGRESS,
            'requires_note' => false,
            'tone' => 'warn',
        ],
        'wait_for_parts' => [
            'label' => 'Mark waiting for parts',
            'target' => self::STATUS_WAITING_FOR_PARTS,
            'requires_note' => true,
            'tone' => 'warn',
        ],
        'resume_work' => [
            'label' => 'Resume work',
            'target' => self::STATUS_IN_PROGRESS,
            'requires_note' => false,
            'tone' => 'warn',
        ],
        'complete' => [
            'label' => 'Mark completed',
            'target' => self::STATUS_COMPLETED,
            'requires_note' => false,
            'tone' => 'ok',
        ],
        'cancel' => [
            'label' => 'Cancel request',
            'target' => self::STATUS_CANCELLED,
            'requires_note' => true,
            'tone' => 'danger',
        ],
    ];

    private static ?StateMachine $machine = null;

    public static function machine(): StateMachine
    {
        if (self::$machine !== null) {
            return self::$machine;
        }

        // Symfony StateMachine requires a single input place per Transition instance.
        $definition = (new DefinitionBuilder())
            ->addPlaces(self::STATUSES)
            ->setInitialPlaces(self::STATUS_REPORTED)
            ->addTransition(new Transition('approve', self::STATUS_REPORTED, self::STATUS_APPROVED))
            ->addTransition(new Transition('start_work', self::STATUS_APPROVED, self::STATUS_IN_PROGRESS))
            ->addTransition(new Transition('wait_for_parts', self::STATUS_IN_PROGRESS, self::STATUS_WAITING_FOR_PARTS))
            ->addTransition(new Transition('resume_work', self::STATUS_WAITING_FOR_PARTS, self::STATUS_IN_PROGRESS))
            ->addTransition(new Transition('complete', self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED))
            ->addTransition(new Transition('complete', self::STATUS_WAITING_FOR_PARTS, self::STATUS_COMPLETED))
            ->addTransition(new Transition('cancel', self::STATUS_REPORTED, self::STATUS_CANCELLED))
            ->addTransition(new Transition('cancel', self::STATUS_APPROVED, self::STATUS_CANCELLED))
            ->addTransition(new Transition('cancel', self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED))
            ->addTransition(new Transition('cancel', self::STATUS_WAITING_FOR_PARTS, self::STATUS_CANCELLED))
            ->build();

        self::$machine = new StateMachine(
            $definition,
            new MethodMarkingStore(true, 'status'),
            null,
            'asset_maintenance_lifecycle',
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

    public static function apply(string $currentStatus, string $transition): string
    {
        if (!self::canTransition($currentStatus, $transition)) {
            throw new RuntimeException(sprintf(
                'Maintenance transition "%s" is not permitted from status "%s".',
                $transition,
                $currentStatus,
            ));
        }
        $subject = self::subject($currentStatus);
        self::machine()->apply($subject, $transition);
        return $subject->getStatus();
    }

    /**
     * @return list<array{name:string, label:string, target:string, requires_note:bool, tone:string}>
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
    public static function statusMeta(string $status): array
    {
        return self::STATUS_META[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'tone' => 'muted'];
    }

    /** @return array{label:string, tone:string} */
    public static function priorityMeta(string $priority): array
    {
        return self::PRIORITY_META[$priority] ?? ['label' => ucfirst($priority), 'tone' => 'muted'];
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
