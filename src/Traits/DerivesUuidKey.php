<?php

namespace ThreeLeaf\Biblioteca\Traits;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use ThreeLeaf\Biblioteca\Utils\UuidUtil;

/**
 * Choose the primary key of a new record whose model derives the key from its identifying fields.
 *
 * The key accessor of the model derives an empty key, for example an author ID from the first and last name.
 * A stored key never changes, so after a rename the record still holds the key of its old name. A new record
 * with that old name would derive the same key, and the insert would fail. Such a new record gets the next key
 * of a fixed sequence, in which each key is derived from the one before it. While the renamed record is stored,
 * the same new record therefore gets the same key when it is deleted and created again, as when a chapter is
 * parsed again. After the renamed record is deleted, its key is free and is used first.
 *
 * When the record that holds a key has the same identifying fields, the new record is a duplicate. It keeps that
 * key, so the database rejects it. For a book without a publisher this is the only guard, because unique indexes
 * on the supported drivers treat null values as different. Once a renamed or reassigned record is deleted and its
 * derived key is freed, a new create with the same fields can insert a second row if another null-publisher book
 * already holds a later key in the sequence. Rows whose publisher was later set to null hold keys derived from
 * that publisher, so they do not guard the null-publisher key either.
 *
 * Use this trait together with {@link HasUuids}.
 *
 * @mixin Model
 */
trait DerivesUuidKey
{
    /**
     * Set the key of a new record. Eloquent calls this before each insert.
     *
     * A key that is already set is not changed, because the caller can have used it.
     *
     * @return void
     */
    public function setUniqueIds(): void
    {
        $keyName = $this->getKeyName();

        if (empty($this->attributes[$keyName])) {
            $derivedKey = $this->getAttribute($keyName);
            $key = $derivedKey;
            while ($this->isKeyOfRenamedRecord($key, $derivedKey)) {
                $key = UuidUtil::generateX500Uuid("uid=$key");
            }
            $this->setAttribute($keyName, $key);
        }

        parent::setUniqueIds();
    }

    /**
     * Tell whether a stored record holds a key but has other identifying fields than the new record.
     *
     * @param string $key        The key to look up.
     * @param string $derivedKey The key derived from the identifying fields of the new record.
     *
     * @return bool True if the key belongs to a renamed, renumbered or moved record.
     */
    private function isKeyOfRenamedRecord(string $key, string $derivedKey): bool
    {
        /* Read from the write connection: a replica that lags does not show a record that was just stored. */
        $record = $this->newQueryWithoutScopes()->useWritePdo()->find($key);

        if ($record === null) {
            return false;
        }

        /* Without its key, the record derives one from the fields that it has now. */
        $record->offsetUnset($this->getKeyName());

        return $record->getAttribute($this->getKeyName()) !== $derivedKey;
    }
}
