<?php

namespace Base\Company\Deadline;

use Base\Company\Entity\Deadline;

/**
 * Documents another package attaches to a deadline - a return's worksheet, a statement to send -, shown as buttons on
 * the deadline's page of the back office (« Échéances »), beside « Modifier » and « Traitée », and as one discreet
 * icon on its row of the list.
 *
 * A service implementing it is tagged `company.deadline_documents` (autoconfigured); the deadlines' screen asks every
 * one of them. supports() is asked for each row of the list, documents() on the deadline's page alone: supports()
 * stays cheap (the deadline's obligationKey, its title), documents() may read what it needs.
 */
interface DeadlineDocumentsInterface
{
    public const TAG = 'company.deadline_documents';

    /** Whether this deadline has documents of this provider. */
    public function supports(Deadline $deadline): bool;

    /**
     * The deadline's documents, in the order of their buttons.
     *
     * @return list<DeadlineDocument>
     */
    public function documents(Deadline $deadline): array;
}
