<?php

namespace Helper;

/** Extended user fields seeded straight into the database: a column of e107_user_extended and the field's struct row, which the Db module removes after the test. */
class ExtendedFieldFixture extends AppFixture
{
	/**
	 * Add $column to e107_user_extended as TEXT, with the struct row of a field members may write and that applies to them; take the column out again with {@see ExtendedFieldFixture::dropExtendedFieldColumn()}.
	 *
	 * @param string $column the column, user_ and the field's name
	 * @param int $type the field's EUF_* type
	 * @param string $text the field's label
	 * @return void
	 */
	public function haveExtendedFieldColumn($column, $type, $text)
	{
		$this->db()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.$column.' TEXT');

		$this->db()->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => (string) substr($column, 5),
			'user_extended_struct_text'       => $text,
			'user_extended_struct_type'       => $type,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));
	}

	/**
	 * @param string $column a column of e107_user_extended, which may be absent
	 * @return void
	 */
	public function dropExtendedFieldColumn($column)
	{
		$dbh = $this->db()->_getDbh();
		$present = $dbh->prepare('SHOW COLUMNS FROM e107_user_extended LIKE ?');
		$present->execute(array($column));

		if($present->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.$column);
		}
	}
}
