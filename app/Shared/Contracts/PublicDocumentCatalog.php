<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicDocumentData;

interface PublicDocumentCatalog
{
    /** @return list<PublicDocumentData> Only publicly published documents. */
    public function listPublicDocuments(?string $gefId = null): array;
}
