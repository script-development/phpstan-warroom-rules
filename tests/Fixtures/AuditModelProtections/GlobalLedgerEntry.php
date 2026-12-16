<?php

declare(strict_types = 1);

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A model in the global namespace, matching no default suffix. Only an empty
 * `auditModelNamespacePrefixes` entry brings it into scope: an empty prefix
 * names the global namespace, as it does for every `NamespacePrefix` match.
 */
final class GlobalLedgerEntry extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;
}
