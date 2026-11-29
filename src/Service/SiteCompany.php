<?php

namespace Base\Company\Service;

use Base\Company\Model\CompanyIdentity;
use Base\Company\Siren;
use Base\Service\SettingBagInterface;
use Omnistate\Omnistate;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The site's own company: its SIREN, typed on the back office's settings
 * page (company.siren), and - when omnisense/omnistate is installed with a
 * register that knows French companies (omnistate/annuaire-entreprises) -
 * its identity as the registers hold it: legal name, legal form, head
 * office, creation date. The identity is kept a day; a register that does
 * not answer gives no identity for a quarter of an hour, never an error.
 */
class SiteCompany
{
    /** The setting holding the SIREN, as its nine digits. */
    public const SIREN = 'company.siren';

    private const KEPT = 86400;
    private const KEPT_AFTER_FAILURE = 900;

    public function __construct(
        private readonly SettingBagInterface $settings,
        private readonly CacheInterface $cache,
        private readonly ?Omnistate $omnistate = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** Its nine digits; null until it is typed on the settings page, or when what is stored is not a SIREN. */
    public function siren(): ?string
    {
        $siren = Siren::normalize((string) $this->settings->getScalar(self::SIREN));

        return Siren::isValid($siren) ? $siren : null;
    }

    /** Whether the registers can be read here: omnisense/omnistate is installed. */
    public function hasRegisters(): bool
    {
        return null !== $this->omnistate;
    }

    /**
     * Its identity from the registers, by default the site's own SIREN; null
     * without a SIREN, without omnistate, when the register does not know it
     * or does not answer.
     */
    public function identity(?string $siren = null): ?CompanyIdentity
    {
        $siren = null === $siren ? $this->siren() : Siren::normalize($siren);
        if (null === $siren || null === $this->omnistate) {
            return null;
        }

        return $this->cache->get('company.identity.v2.'.$siren, function (ItemInterface $item) use ($siren): ?CompanyIdentity {
            $item->expiresAfter(self::KEPT);
            try {
                $company = $this->omnistate->company($siren);
            } catch (\Throwable $e) {
                // Not answering, its usage policy holding the call, no register for French companies installed.
                $item->expiresAfter(self::KEPT_AFTER_FAILURE);
                $this->logger?->warning('The registers did not give the company {siren}: {message}', ['siren' => $siren, 'message' => $e->getMessage()]);

                return null;
            }
            if (null === $company) {
                return null;
            }
            $address = $company->headOffice?->address;

            return new CompanyIdentity(
                siren: $siren,
                legalName: $company->legalName ?? $company->name,
                legalForm: $company->legalForm?->label,
                headOffice: null !== $address && '' !== (string) $address ? (string) $address : null,
                createdOn: $company->createdOn,
                legalFormCode: $company->legalForm?->code,
            );
        });
    }
}
