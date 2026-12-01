<?php

namespace Base\Company\Service;

use Base\Company\Entity\Deadline;
use Base\Contract\UnitOfWork;
use Base\Database\Repository\Repositories;
use Omnistate\Model\Filing;
use Omnistate\Model\Period;
use Omnistate\Model\SignIn;
use Omnistate\Model\SignInChallenge;
use Omnistate\Registry\FilingStatusInterface;

/**
 * The company's computed deadlines checked against its online tax account (omnistate/france's TaxAccount:
 * impots.gouv.fr's professional space), as a person asks it from the deadlines' page: the image to copy shown,
 * the identifiers typed there and then, sent to the administration alone and kept nowhere; the account read,
 * nothing filed, paid or changed there; each deadline the account shows filed or paid marked done, for its date.
 *
 * Once a check, by hand: the account asks for the image's characters every time, a program never answers it.
 * A page that does not read as expected marks nothing (the register's exception, passed on).
 */
class FilingCheck
{
    public function __construct(
        private readonly SiteCompany $company,
        private readonly Repositories $repositories,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?FilingStatusInterface $account = null,
    ) {
    }

    /** Whether a check can be made: a filing register installed and the site's SIREN set. */
    public function isAvailable(): bool
    {
        return null !== $this->account && null !== $this->company->siren();
    }

    /** The register's name, as the computed deadlines' keys begin: "france". */
    public function source(): ?string
    {
        return $this->account?->name();
    }

    /** The sign-in's first step: the image to copy, the state to give back with what the person typed. */
    public function challenge(): SignInChallenge
    {
        return $this->account()->challenge();
    }

    /**
     * Signs in with what the person typed, reads the filings of the year past and the year to come, and marks done
     * the computed deadlines they settle.
     *
     * @return list<Deadline> the deadlines marked done by this check
     */
    public function check(SignInChallenge $challenge, #[\SensitiveParameter] SignIn $signIn, ?\DateTimeImmutable $today = null): array
    {
        $account = $this->account();
        $siren = $this->company->siren() ?? throw new \LogicException('The site\'s SIREN is not set.');
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $session = $account->signIn($challenge, $signIn);
        $filings = $account->filings($session, $siren, Period::between($today->modify('-1 year'), $today->modify('+1 year')));

        $settled = [];
        foreach ($filings as $filing) {
            if ($filing->isFiled() || $filing->isPaid()) {
                $settled[DeadlineSync::key($filing)] = $filing;
            }
        }
        $marked = [];
        foreach ($this->repositories->of(Deadline::class)->findAll() as $deadline) {
            if (!$deadline instanceof Deadline || !$deadline->isComputed() || $deadline->isDone($today)) {
                continue;
            }
            if (isset($settled[$deadline->getObligationKey()])) {
                $deadline->setDoneFor($deadline->getDueOn());
                $marked[] = $deadline;
            }
        }
        $this->unitOfWork->flush();

        return $marked;
    }

    private function account(): FilingStatusInterface
    {
        return $this->account ?? throw new \LogicException('No filing register is installed (omnistate/france).');
    }
}
