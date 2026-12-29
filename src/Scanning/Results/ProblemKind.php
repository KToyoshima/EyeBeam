<?php

namespace EyeBeam\Scanning\Results;

enum ProblemKind: string
{
    case ConnectionCouldNotBeRead = 'connection_could_not_be_read';
    case ModelCouldNotBeRead = 'model_could_not_be_read';
    case RelationshipCouldNotBeRead = 'relationship_could_not_be_read';
    case ModelHasNoTable = 'model_has_no_table';
    case TableHasNoModel = 'table_has_no_model';
    case RelationshipColumnIsMissing = 'relationship_column_is_missing';
    case RelationshipHasNoForeignKey = 'relationship_has_no_foreign_key';
    case ForeignKeyHasNoRelationship = 'foreign_key_has_no_relationship';

    /**
     * Whether the scan result is incomplete because of this problem.
     */
    public function meansScanIsIncomplete(): bool
    {
        return in_array($this, [
            self::ConnectionCouldNotBeRead,
            self::ModelCouldNotBeRead,
            self::RelationshipCouldNotBeRead,
        ], true);
    }
}
