<?php

namespace Base\Company\Controller\Admin\Deadline;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Company\Controller\Admin\Crud\DeadlineCrudController;
use Base\Company\Service\DeadlineSync;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/** « Calculer les obligations »: the company's obligations of the next twelve months written again as deadlines (DeadlineSync). */
#[CrudAction('/sync', crud: DeadlineCrudController::class)]
final class SyncObligations extends AbstractCrudAction
{
    public function __construct(private readonly ?DeadlineSync $sync = null)
    {
    }

    public function __invoke(): Response
    {
        $report = $this->sync?->sync();
        if (null === $report || $report->isSkipped()) {
            $this->addFlash('warning', new TranslatableMessage('admin.deadline.sync_skipped', ['reason' => $report?->skipped ?? '-'], 'company'));
        } else {
            $this->addFlash('success', new TranslatableMessage('admin.deadline.synced', ['added' => $report->added, 'updated' => $report->updated, 'removed' => $report->removed], 'company'));
        }

        return $this->redirectToIndex();
    }
}
