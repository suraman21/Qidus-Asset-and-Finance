<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\MaintenanceWorkflow;
use PHPUnit\Framework\TestCase;

final class MaintenanceWorkflowTest extends TestCase
{
    public function testReportedAllowsApproveStartAndCancel(): void
    {
        self::assertTrue(MaintenanceWorkflow::canTransition('reported', 'approve'));
        self::assertTrue(MaintenanceWorkflow::canTransition('reported', 'start_work'));
        self::assertTrue(MaintenanceWorkflow::canTransition('reported', 'cancel'));
        self::assertFalse(MaintenanceWorkflow::canTransition('reported', 'complete'));
        self::assertFalse(MaintenanceWorkflow::canTransition('reported', 'wait_for_parts'));
        self::assertFalse(MaintenanceWorkflow::canTransition('reported', 'resume_work'));
    }

    public function testFullRepairLifecycleWithPartsHold(): void
    {
        self::assertTrue(MaintenanceWorkflow::canTransition('approved', 'start_work'));
        self::assertTrue(MaintenanceWorkflow::canTransition('approved', 'cancel'));
        self::assertFalse(MaintenanceWorkflow::canTransition('approved', 'complete'));

        self::assertTrue(MaintenanceWorkflow::canTransition('in_progress', 'wait_for_parts'));
        self::assertTrue(MaintenanceWorkflow::canTransition('in_progress', 'complete'));
        self::assertTrue(MaintenanceWorkflow::canTransition('in_progress', 'cancel'));

        self::assertTrue(MaintenanceWorkflow::canTransition('waiting_for_parts', 'resume_work'));
        self::assertTrue(MaintenanceWorkflow::canTransition('waiting_for_parts', 'complete'));
        self::assertTrue(MaintenanceWorkflow::canTransition('waiting_for_parts', 'cancel'));
    }

    public function testTerminalStatesHaveNoTransitions(): void
    {
        self::assertSame([], MaintenanceWorkflow::allowedTransitions('completed'));
        self::assertSame([], MaintenanceWorkflow::allowedTransitions('cancelled'));
    }

    public function testMetaHelpersReturnValidTones(): void
    {
        foreach (MaintenanceWorkflow::STATUSES as $status) {
            $meta = MaintenanceWorkflow::statusMeta($status);
            self::assertNotSame('', $meta['label']);
            self::assertContains($meta['tone'], ['ok', 'warn', 'danger', 'muted', 'info']);
        }
        foreach (MaintenanceWorkflow::PRIORITIES as $priority) {
            $meta = MaintenanceWorkflow::priorityMeta($priority);
            self::assertNotSame('', $meta['label']);
            self::assertContains($meta['tone'], ['ok', 'warn', 'danger', 'muted', 'info']);
        }
    }
}
