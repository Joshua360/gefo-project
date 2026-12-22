<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\Contracts\PublicDocumentCatalog;

/** No documents are public until the document repository (F03) is built. */
final class NoPublicDocuments implements PublicDocumentCatalog
{
    public function listPublicDocuments(?string $gefId = null): array
    {
        return [];
    }
}
