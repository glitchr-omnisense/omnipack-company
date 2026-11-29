<?php

namespace Base\Company\Controller\Admin\Crud;

use Base\Admin\Attribute\AdminAction;
use Base\Admin\Attribute\OpenToAdmins;
use Base\Admin\Config\Action;
use Base\Admin\Config\Actions;
use Base\Admin\Config\Crud;
use Base\Admin\Controller\AbstractCrudController;
use Base\Admin\Filter\Filters;
use Base\Company\Entity\Deadline;
use Base\Company\Form\SirenType;
use Base\Company\Siren;
use Base\Field\BooleanField;
use Base\Field\DateField;
use Base\Field\TextareaField;
use Base\Field\TextField;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The company's deadlines, written by the site's administrators: the
 * title, the date, whether it comes back each year, the company it
 * concerns where a site holds several (empty: the site's own), notes; and,
 * on a row, "Done" - its next occurrence handled, reminded no more.
 */
#[OpenToAdmins(actions: ['markDone'])]
class DeadlineCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Deadline::class;
    }

    public static function getPreferredIcon(): ?string
    {
        return 'fa-solid fa-calendar-day';
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)->setDefaultSort(['dueOn' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('yearly')->add('dueOn');
    }

    public function configureActions(Actions $actions): Actions
    {
        $done = Action::new('markDone', '@company.admin.deadline.mark_done', 'fa-solid fa-check')
            ->linkToCrudAction('markDone')
            ->displayIf(static fn (Deadline $deadline): bool => !$deadline->isDone());

        return parent::configureActions($actions)
            ->add(Actions::PAGE_INDEX, $done)
            ->add(Actions::PAGE_DETAIL, $done);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', '@company.admin.deadline.title')->setColumns(6);
        yield DateField::new('dueOn', '@company.admin.deadline.due_on')->setColumns(3);
        yield BooleanField::new('yearly', '@company.admin.deadline.yearly')->setColumns(3);
        yield TextField::new('siren', '@company.admin.deadline.siren')->setFormType(SirenType::class)->setRequired(false)
            ->formatValue(static fn ($siren) => Siren::format($siren) ?? $siren)
            ->setHelp('@company.admin.deadline.siren_help')->setColumns(6);
        yield DateField::new('doneFor', '@company.admin.deadline.done_for')->setRequired(false)
            ->setHelp('@company.admin.deadline.done_for_help')->setColumns(6);
        yield TextareaField::new('notes', '@company.admin.deadline.notes')->setRequired(false)->setColumns(12)->hideOnIndex();
    }

    /** Its next occurrence handled: no reminder for it any more; a yearly deadline moves on to the next year. */
    #[AdminAction('/{entityId}/done')]
    public function markDone(string $entityId): Response
    {
        $deadline = $this->findEntity($entityId);
        if (!$deadline instanceof Deadline) {
            throw $this->createNotFoundException();
        }
        $deadline->markDone();
        $this->unitOfWork->flush();
        $this->addFlash('success', new TranslatableMessage('admin.deadline.marked_done', ['title' => $deadline->getTitle()], 'company'));

        return $this->redirectToIndex();
    }
}
