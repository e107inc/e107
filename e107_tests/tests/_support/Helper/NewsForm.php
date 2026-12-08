<?php

namespace Helper;

use Test\Rows;

/**
 * The admin area's form for a news item, as a browser meets it.
 */
class NewsForm extends AppFixture
{
	const PAGE = '/e107_admin/newspost.php?mode=main&action=';

	const CREATE = self::PAGE.'create';

	const EDIT = self::PAGE.'edit&id=';

	const SAVE = '#etrigger-submit';

	/** The id of the editor area the form draws for an item's body. */
	const BODY = 'news-body';

	const TABLE = E107Base::E107_MYSQL_PREFIX.'news';

	/**
	 * @param array $columns the columns this news item is about; {@see Rows::news()} fills in the rest
	 * @return int the item's id
	 */
	public function haveNewsItem(array $columns)
	{
		return (int) $this->db()->haveInDatabase(self::TABLE, Rows::news($columns));
	}

	/**
	 * Open the edit form of a news item as whoever is signed in.
	 *
	 * @param int $id
	 * @return void
	 */
	public function amEditingNewsItem($id)
	{
		$this->browser()->amOnPage(self::EDIT.$id);
	}
}
