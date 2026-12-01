<?php

namespace Base\Company\Controller\Admin\Deadline;

use Base\Admin\Attribute\CrudAction;
use Base\Admin\Config\Action;
use Base\Admin\Controller\AbstractCrudAction;
use Base\Company\Controller\Admin\Crud\DeadlineCrudController;
use Base\Company\Entity\Deadline;
use Base\Company\Service\FilingCheck;
use Omnistate\Exception\OmnistateException;
use Omnistate\Model\SignIn;
use Omnistate\Model\SignInChallenge;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * « Vérifier sur impots.gouv »: the tax account read as the administrator signs in to it. Shown, the image to copy
 * and the two fields; posted, the deadlines it shows filed or paid marked done. One attempt a post, never retried
 * (the account locks). The identifiers are posted once and kept nowhere; the sign-in's state stays in the session,
 * for that check alone.
 */
#[CrudAction('/check', methods: ['GET', 'POST'], crud: DeadlineCrudController::class)]
final class CheckFilings extends AbstractCrudAction
{
    /** Where the sign-in begun waits for what the administrator types: the session, for one check. */
    private const CHALLENGE = 'company.filing_check';

    public function __construct(private readonly ?FilingCheck $filingCheck = null)
    {
    }

    public function __invoke(Request $request): Response
    {
        $check = $this->filingCheck;
        if (null === $check || !$check->isAvailable()) {
            throw $this->createNotFoundException();
        }
        $session = $request->getSession();

        if ($request->isMethod('POST')) {
            $begun = $session->get(self::CHALLENGE);
            $session->remove(self::CHALLENGE);
            if (!\is_array($begun) || !\is_string($begun['state'] ?? null)) {
                $this->addFlash('warning', new TranslatableMessage('admin.deadline.check_expired', [], 'company'));

                return $this->redirect($this->crudUrl('checkFilings'));
            }
            $challenge = new SignInChallenge($begun['state'], \is_string($begun['image'] ?? null) ? $begun['image'] : null);
            $signIn = new SignIn($request->request->getString('identifier'), $request->request->getString('password'), $request->request->getString('answer'));
            $request->request->remove('password');
            try {
                $marked = $check->check($challenge, $signIn);
            } catch (OmnistateException $e) {
                $this->addFlash('warning', new TranslatableMessage('admin.deadline.check_failed', ['reason' => $e->getMessage()], 'company'));

                return $this->redirectToIndex();
            }
            $this->addFlash('success', new TranslatableMessage('admin.deadline.checked', [
                'count' => \count($marked),
                'titles' => implode(', ', array_map(static fn (Deadline $d): string => $d->getTitle(), $marked)),
            ], 'company'));

            return $this->redirectToIndex();
        }

        try {
            $challenge = $check->challenge();
        } catch (OmnistateException $e) {
            $this->addFlash('warning', new TranslatableMessage('admin.deadline.check_failed', ['reason' => $e->getMessage()], 'company'));

            return $this->redirectToIndex();
        }
        $session->set(self::CHALLENGE, ['state' => $challenge->state, 'image' => $challenge->image]);

        return $this->renderCrud('@Company/admin/filing_check.html.twig', [
            'image' => $challenge->image,
            'source' => $check->source(),
            'back' => $this->crudUrl(Action::INDEX),
        ]);
    }
}
