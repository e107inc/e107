<?php
namespace Test;

/**
 * Says why the database refused a test's clean-up, and takes away the rows a test planted. Keep this in PHP 5.6 syntax.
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

		return self::refusal($db, $db->delete($table, $column.' IN ('.implode(',', array_map('intval', $ids)).')'));
	}

	/**
	 * @param \e_db $db the connection that ran the query
	 * @param mixed $result what the query returned; only false is a refusal, so a delete that matched nothing is not one
	 * @return string why the database refused the query; empty when it did not
	 */
	public static function refusal(\e_db $db, $result)
	{
		return $result === false ? $db->getLastErrorText() : '';
	}

	/**
	 * @param string[] $refusals what {@see PlantedRows::refusal()} or {@see PlantedRows::delete()} returned, one per query
	 * @return string each distinct reason once, one per line; empty when there is none
	 */
	public static function joined(array $refusals)
	{
		return implode("\n", array_unique(array_filter($refusals)));
	}
}
