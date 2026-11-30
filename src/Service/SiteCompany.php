<?php

namespace Base\Company\Service;

use Base\Company\Model\CompanyIdentity;
use Base\Company\Siren;
use Base\Service\SettingBagInterface;
use Omnistate\Omnistate;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The site's own company: its SIREN, typed on the back office's settings
 * page (company.siren), and - when omnisense/omnistate is installed with a
 * register that knows French companies (omnistate/annuaire-entreprises) -
 * its identity as the registers hold it: legal name, legal form, head
 * office, creation date. The identity is kept a day, and its last good
 * answer without end: a register that does not answer gives that last
 * answer (asked again a quarter of an hour later), never an error - nothing
 * only when it never answered.
 */
class SiteCompany
{
    /** The setting holding the SIREN, as its nine digits. */
    public const SIREN = 'company.siren';

    /** An answer is asked again after a day; a register that does not answer, after a quarter of an hour. */
    private const KEPT = 86400;
    private const KEPT_AFTER_FAILURE = 900;
    private const KEY = 'company.identity.v3.';
    /** The last good answer, kept without end: served while the register does not answer. */
    private const LAST_GOOD = 'company.identity.last.';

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

        return $this->cache->get(self::KEY.$siren, function (ItemInterface $item) use ($siren): ?CompanyIdentity {
            $item->expiresAfter(self::KEPT);
            try {
                $company = $this->omnistate->company($siren);
            } catch (\Throwable $e) {
                // Not answering, its usage policy holding the call, no register for French companies installed: the
                // last good answer, asked again in a quarter of an hour.
                $item->expiresAfter(self::KEPT_AFTER_FAILURE);
                $this->logger?->warning('The registers did not give the company {siren}: {message}', ['siren' => $siren, 'message' => $e->getMessage()]);

                return $this->lastGood($siren);
            }
            if (null === $company) {
                return null;
            }
            $address = $company->headOffice?->address;
            $identity = new CompanyIdentity(
                siren: $siren,
                legalName: $company->legalName ?? $company->name,
                legalForm: $company->legalForm?->label,
                headOffice: null !== $address && '' !== (string) $address ? (string) $address : null,
                createdOn: $company->createdOn,
                legalFormCode: $company->legalForm?->code,
                legalFormShort: $company->legalForm?->short,
                street: $address?->street,
                postcode: $address?->postalCode,
                city: $address?->city,
                readAt: new \DateTimeImmutable(),
            );
            $this->keep($identity);

            return $identity;
        });
    }

    /**
     * The identity as it was last read, from the cache alone - the register is not asked: for code that must not build
     * this service (a value resolved while the container builds the services that read it). The day's answer, else
     * the last good one; null when the register never answered.
     */
    public static function remembered(CacheItemPoolInterface $cache, string $siren): ?CompanyIdentity
    {
        if (null === $siren = Siren::normalize($siren)) {
            return null;
        }
        foreach ([self::KEY, self::LAST_GOOD] as $key) {
            try {
                $item = $cache->getItem($key.$siren);
            } catch (\Throwable) {
                continue;
            }
            if ($item->isHit() && $item->get() instanceof CompanyIdentity) {
                return $item->get();
            }
        }

        return null;
    }

    /** The last answer the register gave for that SIREN, kept without end. */
    private function lastGood(string $siren): ?CompanyIdentity
    {
        if (!$this->cache instanceof CacheItemPoolInterface) {
            return null;
        }
        $item = $this->cache->getItem(self::LAST_GOOD.$siren);
        $identity = $item->isHit() ? $item->get() : null;

        return $identity instanceof CompanyIdentity ? $identity : null;
    }

    private function keep(CompanyIdentity $identity): void
    {
        if ($this->cache instanceof CacheItemPoolInterface) {
            $this->cache->save($this->cache->getItem(self::LAST_GOOD.$identity->siren)->set($identity)->expiresAfter(null));
        }
    }
}
