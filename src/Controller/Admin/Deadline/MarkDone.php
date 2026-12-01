<?php

namespace Base\Company\Controller\Admin\Deadline;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Company\Controller\Admin\Crud\DeadlineCrudController;
use Base\Company\Entity\Deadline;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/** « Traitée »: its next occurrence handled, no reminder for it any more; a yearly deadline moves on to the next year. */
#[CrudAction('/{entityId}/done', crud: DeadlineCrudController::class)]
final class MarkDone extends AbstractCrudAction
{
    public function __invoke(string $entityId): Response
    {
        $deadline = $this->findEntity($entityId);
        if (!$deadline instanceof Deadline) {
            throw $this->createNotFoundException();
        }
        $deadline->markDone();
        $this->unitOfWork()->flush();
        $this->addFlash('success', new TranslatableMessage('admin.deadline.marked_done', ['title' => $deadline->getTitle()], 'company'));

        return $this->redirectToIndex();
    }
}
