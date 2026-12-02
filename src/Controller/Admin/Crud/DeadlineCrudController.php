<?php

namespace Base\Company\Controller\Admin\Crud;

use Base\Admin\Attribute\OpenToAdmins;
use Base\Admin\Config\Action;
use Base\Admin\Config\Actions;
use Base\Admin\Config\Crud;
use Base\Admin\Controller\AbstractCrudController;
use Base\Admin\Filter\Filters;
use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\Entity\Deadline;
use Base\Company\Form\SirenType;
use Base\Company\Service\CompanyObligations;
use Base\Company\Service\FilingCheck;
use Base\Company\Siren;
use Base\Field\BooleanField;
use Base\Field\DateField;
use Base\Field\TextareaField;
use Base\Field\TextField;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The company's deadlines, written by the site's administrators: the
 * title, the date, whether it comes back each year, the company it
 * concerns where a site holds several (empty: the site's own), notes; and,
 * on a row, "Done" - its next occurrence handled, reminded no more.
 *
 * With omnisense/omnistate's obligations, the company's legal and tax
 * obligations are rows too (DeadlineSync): « Calculer les obligations »
 * writes them again; a computed row keeps its title, date and company -
 * the register's - and shows the office, the form, the legal basis, the
 * official page, the date online, an unconfirmed date and a condition;
 * its notes and "Done" stay the administrator's.
 *
 * The actions are pages of their own beside it (Base\Company\Controller\Admin\Deadline\MarkDone,
 * SyncObligations, CheckFilings); the buttons are here.
 *
 * With a filing register (omnistate/france), « Vérifier sur impots.gouv » reads the company's online tax
 * account as the administrator signs in to it there and then (FilingCheck): what it shows filed or paid is
 * marked done. The identifiers are posted once and kept nowhere; the sign-in's state stays in the session,
 * for that check alone.
 *
 * Other packages' documents of a deadline (Base\Company\Deadline\DeadlineDocumentsInterface): one button each on
 * the deadline's page, after « Modifier » and « Traitée », and a discreet icon on its row of the list opening that
 * page. Without any, both are as they were.
 */
#[OpenToAdmins(actions: ['markDone', 'syncObligations', 'checkFilings'])]
class DeadlineCrudController extends AbstractCrudController
{
    private ?CompanyObligations $obligations = null;
    private ?TranslatorInterface $translator = null;
    private ?FilingCheck $filingCheck = null;
    /** @var iterable<DeadlineDocumentsInterface> */
    private iterable $documents = [];

    /** What decides the buttons: the obligations and the filing register there or not. */
    #[Required]
    public function setCompanyServices(CompanyObligations $obligations, TranslatorInterface $translator, FilingCheck $filingCheck): void
    {
        $this->obligations = $obligations;
        $this->translator = $translator;
        $this->filingCheck = $filingCheck;
    }

    /** The providers of documents of a deadline (tagged company.deadline_documents). */
    #[Required]
    public function setDeadlineDocuments(#[AutowireIterator(DeadlineDocumentsInterface::TAG)] iterable $documents): void
    {
        $this->documents = $documents;
    }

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

        $actions = parent::configureActions($actions)
            ->add(Actions::PAGE_INDEX, $done)
            ->add(Actions::PAGE_DETAIL, $done);
        if ($this->obligations?->isAvailable()) {
            $actions->add(Actions::PAGE_INDEX, Action::new('syncObligations', '@company.admin.deadline.sync', 'fa-solid fa-rotate')
                ->createAsGlobalAction()
                ->linkToCrudAction('syncObligations'));
        }

        if ($this->filingCheck?->isAvailable()) {
            $actions->add(Actions::PAGE_INDEX, Action::new('checkFilings', '@company.admin.deadline.check', 'fa-solid fa-magnifying-glass')
                ->createAsGlobalAction()
                ->linkToCrudAction('checkFilings'));
        }

        // A row with documents: an icon opening its page, where they are.
        if ($this->hasDocumentProviders()) {
            $actions->add(Actions::PAGE_INDEX, Action::new('documents', '@company.admin.deadline.documents', 'fa-solid fa-paperclip')
                ->linkToCrudAction(Action::DETAIL)
                ->displayIf(fn (mixed $deadline): bool => $deadline instanceof Deadline && $this->supported($deadline)));
        }

        return $actions;
    }

    /** The deadline's page: its documents' buttons added once it is known (the actions are configured before). */
    protected function renderCrud(string $template, array $parameters): Response
    {
        if ('@Admin/crud/detail.html.twig' === $template && ($parameters['entity'] ?? null) instanceof Deadline && ($parameters['actions'] ?? null) instanceof Actions) {
            $this->addDocumentActions($parameters['actions'], $parameters['entity']);
        }

        return parent::renderCrud($template, $parameters);
    }

    /** One button per document of the providers supporting the deadline, after the page's own. */
    private function addDocumentActions(Actions $actions, Deadline $deadline): void
    {
        $n = 0;
        foreach ($this->documents as $provider) {
            if (!$provider->supports($deadline)) {
                continue;
            }
            foreach ($provider->documents($deadline) as $document) {
                $actions->add(Actions::PAGE_DETAIL, Action::new('document'.$n++, $document->label, $document->icon)->linkToUrl($document->url));
            }
        }
    }

    private function hasDocumentProviders(): bool
    {
        foreach ($this->documents as $provider) {
            return true;
        }

        return false;
    }

    private function supported(Deadline $deadline): bool
    {
        foreach ($this->documents as $provider) {
            if ($provider->supports($deadline)) {
                return true;
            }
        }

        return false;
    }

    public function configureFields(string $pageName): iterable
    {
        // A computed row: its title, date and company are the register's (company:deadlines:sync writes them again).
        $computed = ($entity = $this->adminContext->getEntity()) instanceof Deadline && $entity->isComputed();
        yield TextField::new('title', '@company.admin.deadline.title')->setColumns(6)->setDisabled($computed);
        yield DateField::new('dueOn', '@company.admin.deadline.due_on')->setColumns(3)->setDisabled($computed);
        // The list's column of what to know about the date: online later, the usual date to be confirmed, conditional.
        yield TextField::new('onlineDueOn', '@company.admin.deadline.marks')->onlyOnIndex()
            ->formatValue(fn ($online, $deadline) => $this->marks($deadline));
        yield BooleanField::new('yearly', '@company.admin.deadline.yearly')->setColumns(3)->setDisabled($computed);
        yield TextField::new('siren', '@company.admin.deadline.siren')->setFormType(SirenType::class)->setRequired(false)
            ->formatValue(static fn ($siren) => Siren::format($siren) ?? $siren)
            ->setHelp('@company.admin.deadline.siren_help')->setColumns(6)->setDisabled($computed);
        yield DateField::new('doneFor', '@company.admin.deadline.done_for')->setRequired(false)
            ->setHelp('@company.admin.deadline.done_for_help')->setColumns(6);
        yield TextareaField::new('notes', '@company.admin.deadline.notes')->setRequired(false)->setColumns(12)->hideOnIndex();
        yield TextField::new('office', '@company.admin.deadline.office')->onlyOnDetail();
        yield TextField::new('form', '@company.admin.deadline.form')->onlyOnDetail();
        yield TextareaField::new('legalBasis', '@company.admin.deadline.legal_basis')->onlyOnDetail();
        yield TextareaField::new('condition', '@company.admin.deadline.condition')->onlyOnDetail();
        yield TextField::new('sourceUrl', '@company.admin.deadline.source_url')->onlyOnDetail();
        yield TextareaField::new('registerNote', '@company.admin.deadline.register_note')->onlyOnDetail();
    }

    /** A computed row's origin, its office and form, its online date, an unconfirmed date, its condition, its official page. */
    public function configureRecordNote(object $entity): ?string
    {
        if (!$entity instanceof Deadline || !$entity->isComputed() || null === $this->translator) {
            return null;
        }
        $t = fn (string $key, array $parameters = []): string => $this->translator->trans('admin.deadline.note.'.$key, $parameters, 'company');
        $lines = [$t('computed')];
        if ($entity->getOffice()) {
            $lines[] = $t('office', ['office' => $entity->getOffice()]).($entity->getForm() ? ' · '.$t('form', ['form' => $entity->getForm()]) : '');
        }
        if ($entity->getOnlineDueOn()) {
            $lines[] = $t('online', ['date' => $entity->getOnlineDueOn()->format('d/m/Y')]);
        }
        if (!$entity->isConfirmed()) {
            $lines[] = $t('unconfirmed');
        }
        if ($entity->getCondition()) {
            $lines[] = $t('condition', ['condition' => $entity->getCondition()]);
        }
        if ($entity->getRegisterNote()) {
            $lines[] = $t('register_note', ['note' => $entity->getRegisterNote()]);
        }
        if ($entity->getSourceUrl()) {
            $lines[] = $t('source', ['url' => $entity->getSourceUrl()]);
        }

        return implode(' — ', $lines);
    }

    /** What to know about a row's date: « en retard » (past, not done), the date online when later, "date usuelle, à confirmer", "sous condition". */
    private function marks(mixed $deadline): string
    {
        if (!$deadline instanceof Deadline || null === $this->translator) {
            return '';
        }
        $marks = [];
        if ($deadline->isOverdue()) {
            $marks[] = $this->translator->trans('deadline.overdue', [], 'company');
        } elseif ($deadline->isPaperPast()) {
            $marks[] = $this->translator->trans('deadline.paper_past', ['date' => $deadline->getOnlineDueOn()->format('d/m/Y')], 'company');
        }
        if ($deadline->getOnlineDueOn() && !$deadline->isPaperPast()) {
            $marks[] = $this->translator->trans('admin.deadline.online_short', ['date' => $deadline->getOnlineDueOn()->format('d/m/Y')], 'company');
        }
        if (!$deadline->isConfirmed()) {
            $marks[] = $this->translator->trans('deadline.unconfirmed', [], 'company');
        }
        if ($deadline->isConditional()) {
            $marks[] = $this->translator->trans('deadline.conditional', [], 'company');
        }
        if ($deadline->getRegisterNote()) {
            $marks[] = $this->translator->trans('deadline.has_note', [], 'company');
        }

        return implode(' · ', $marks);
    }
}
