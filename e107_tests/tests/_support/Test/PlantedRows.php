<?php
namespace Test;

/**
 * Takes away the rows a test planted, saying why when the database refuses.
 */
final class PlantedRows
{
	/**
	 * Deletes rows by id; a test asserts that what it returns is empty, last in its cleanup.
	 *
	 * @param \e_db $db
	 * @param string $table without the table prefix
	 * @param string $column the table's id column
	 * @param int[] $ids
	 * @return string why the database refused the delete; empty when it did not, or when there was nothing to delete
	 */
	public static function delete(\e_db $db, $table, $column, array $ids)
	{
		if(!$ids)
		{
			return '';
		}

		return $db->createQueryBuilder()->delete($table)->whereIn($column, array_values($ids))->execute() === false ? $db->getLastErrorText() : '';
	}
}
