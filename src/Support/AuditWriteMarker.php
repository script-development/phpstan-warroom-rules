<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Support;

use PHPStan\Analyser\Scope;
use PHPStan\Type\FileTypeMapper;

use function in_array;
use function preg_match;
use function sprintf;

/**
 * Reads the two method markers that let a sanctioned write to a log stand:
 * `@audit-retention-prune <KEY>` on a method that deletes expired rows, and
 * `@audit-anonymisation <KEY>` on one that anonymises them in place. KEY is
 * an ADR id or a ticket key (`ADR-0033`, `ISMS-0072`), so every exemption
 * names the decision behind it. `LogRule` and `LogBuilderTruncateRule` share
 * the markers as they share their identifier.
 */
final class AuditWriteMarker
{
    /** Lower-cased: the call's name is folded before the lookup. */
    private const array MARKERS = [
        '@audit-retention-prune' => ['delete', 'forcedelete', 'forcedeletequietly', 'destroy', 'forcedestroy'],
        '@audit-anonymisation' => ['update', 'upsert'],
    ];

    private const string KEY_PATTERN = '/\A[A-Z][A-Z0-9]*-\d+(?:\s|\z)/';

    /**
     * Null when a keyed marker on the enclosing function exempts the call;
     * otherwise what the error adds about the markers, '' for a call no marker
     * covers (`truncate()` among them).
     */
    public static function hint(string $method, Scope $scope, FileTypeMapper $fileTypeMapper): ?string
    {
        foreach (self::MARKERS as $marker => $methods) {
            if (!in_array($method, $methods, true)) {
                continue;
            }

            $tagged = false;

            foreach (self::tagValues($marker, $scope, $fileTypeMapper) as $value) {
                if (preg_match(self::KEY_PATTERN, $value) === 1) {
                    return null;
                }

                $tagged = true;
            }

            return $tagged
                ? sprintf(' The %s marker on this method names no ADR or ticket key, so it exempts nothing: write `%s <KEY>`.', $marker, $marker)
                : sprintf(' If this is a sanctioned %s, mark the method `%s <ADR or ticket key>`.', $marker === '@audit-anonymisation' ? 'anonymisation' : 'retention prune', $marker);
        }

        return '';
    }

    /**
     * @return list<string>
     */
    private static function tagValues(string $marker, Scope $scope, FileTypeMapper $fileTypeMapper): array
    {
        $function = $scope->getFunction();

        if ($function === null) {
            return [];
        }

        $phpDoc = $fileTypeMapper->getResolvedPhpDoc(
            $scope->getFile(),
            $scope->getClassReflection()?->getName(),
            $scope->getTraitReflection()?->getName(),
            $function->getName(),
            $function->getDocComment(),
        );

        $values = [];

        foreach ($phpDoc->getPhpDocNodes() as $phpDocNode) {
            foreach ($phpDocNode->getTagsByName($marker) as $tag) {
                $values[] = (string) $tag->value;
            }
        }

        return $values;
    }
}
