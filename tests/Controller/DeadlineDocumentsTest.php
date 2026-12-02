<?php

namespace Base\Company\Tests\Controller;

use Base\Admin\Config\Action;
use Base\Admin\Config\Actions;
use Base\Company\Controller\Admin\Crud\DeadlineCrudController;
use Base\Company\Deadline\DeadlineDocument;
use Base\Company\Deadline\DeadlineDocumentsInterface;
use Base\Company\DependencyInjection\CompanyExtension;
use Base\Company\Entity\Deadline;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Another package's documents of a deadline: a button each on the page of the deadline its provider supports, none on
 * another's; a discreet icon on that row of the list; without a provider, the list and the page as they were.
 */
final class DeadlineDocumentsTest extends TestCase
{
    public function testAProvidersDocumentIsAButtonOnTheDeadlineItSupports(): void
    {
        $page = $this->detail($this->controller([new WorksheetDocuments()]), $this->deadline('france|fr.2072|2026'));

        self::assertArrayHasKey(Action::EDIT, $page, 'the page\'s own buttons kept');
        self::assertArrayHasKey('markDone', $page);
        $document = $page['document0'] ?? null;
        self::assertNotNull($document);
        self::assertSame('/admin/worksheet/2026', $document->getUrl());
        self::assertSame('@fixture.worksheet', $document->getLabel());
        self::assertSame('fa-solid fa-file-invoice', $document->getIcon());
        self::assertSame('/admin/statements/2026', $page['document1']->getUrl(), 'every document of the provider');
        self::assertSame(['markDone', 'document0', 'document1'], \array_slice(array_keys($page), -3), 'after the page\'s own');
    }

    public function testNoButtonOnADeadlineItDoesNotSupport(): void
    {
        $controller = $this->controller([new WorksheetDocuments()]);
        $other = $this->deadline('france|fr.2065|2026');

        self::assertSame(array_keys($this->detail($this->controller([]), $other)), array_keys($this->detail($controller, $other)));
    }

    public function testTheRowOfASupportedDeadlineShowsAnIconOpeningItsPage(): void
    {
        $documents = $this->controller([new WorksheetDocuments()])->configureActions(Actions::new())->getAll(Actions::PAGE_INDEX)['documents'] ?? null;

        self::assertNotNull($documents);
        self::assertSame(Action::DETAIL, $documents->getCrudActionName());
        self::assertTrue($documents->isDisplayed($this->deadline('france|fr.2072|2026')));
        self::assertFalse($documents->isDisplayed($this->deadline('france|fr.2065|2026')));
    }

    public function testWithoutProvidersNothingChanges(): void
    {
        $controller = $this->controller([]);
        $deadline = $this->deadline('france|fr.2072|2026');
        $before = array_keys($controller->configureActions(Actions::new())->getAll(Actions::PAGE_DETAIL));

        self::assertArrayNotHasKey('documents', $controller->configureActions(Actions::new())->getAll(Actions::PAGE_INDEX));
        self::assertSame($before, array_keys($this->detail($controller, $deadline)));
    }

    public function testAProviderIsTaggedWhereverRegistered(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());
        (new CompanyExtension())->load([], $container);

        $instanceof = $container->getAutoconfiguredInstanceof()[DeadlineDocumentsInterface::class] ?? null;
        self::assertNotNull($instanceof);
        self::assertArrayHasKey('company.deadline_documents', $instanceof->getTags());
    }

    /** @param list<DeadlineDocumentsInterface> $providers */
    private function controller(array $providers): DeadlineCrudController
    {
        // configureActions() needs none of the controller's services.
        $controller = (new \ReflectionClass(DeadlineCrudController::class))->newInstanceWithoutConstructor();
        $controller->setDeadlineDocuments($providers);

        return $controller;
    }

    /** @return array<string, Action> the deadline's page's actions, its documents added as when rendered */
    private function detail(DeadlineCrudController $controller, Deadline $deadline): array
    {
        $actions = $controller->configureActions(Actions::new());
        (new \ReflectionMethod($controller, 'addDocumentActions'))->invoke($controller, $actions, $deadline);

        return $actions->getAll(Actions::PAGE_DETAIL);
    }

    private function deadline(string $obligationKey): Deadline
    {
        return (new Deadline('Déclaration', new \DateTimeImmutable('2027-05-20')))->setObligationKey($obligationKey);
    }
}

/** A neighbour package's provider: the worksheet and the statements of a fr.2072 deadline. */
final class WorksheetDocuments implements DeadlineDocumentsInterface
{
    public function supports(Deadline $deadline): bool
    {
        return str_contains((string) $deadline->getObligationKey(), '|fr.2072|');
    }

    public function documents(Deadline $deadline): array
    {
        $year = substr((string) $deadline->getObligationKey(), -4);

        return [
            new DeadlineDocument('@fixture.worksheet', '/admin/worksheet/'.$year, 'fa-solid fa-file-invoice'),
            new DeadlineDocument('Relevés', '/admin/statements/'.$year),
        ];
    }
}
