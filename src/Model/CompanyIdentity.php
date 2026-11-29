<?php

namespace Base\Company\Model;

/**
 * The company as the registers hold it (Sirene / RNE through
 * omnisense/omnistate): what a register could not tell is null.
 */
final readonly class CompanyIdentity
{
    public function __construct(
        public string $siren,
        public ?string $legalName = null,
        public ?string $legalForm = null,
        /** The head office's address on one line, as the register writes it. */
        public ?string $headOffice = null,
        public ?\DateTimeImmutable $createdOn = null,
        /** The legal form's code as the register gives it (France: INSEE's legal category, "6540" for an SCI). */
        public ?string $legalFormCode = null,
    ) {
    }
}
