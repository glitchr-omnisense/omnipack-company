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
        /** The legal form's short name, when the register has one: "SARL", "SCI". */
        public ?string $legalFormShort = null,
        /** The head office's street, postal code and city, as the register writes them (often in capitals). */
        public ?string $street = null,
        public ?string $postcode = null,
        public ?string $city = null,
        /** When the register gave this answer: an older one is served while the register does not answer. */
        public ?\DateTimeImmutable $readAt = null,
    ) {
    }
}
