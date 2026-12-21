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

	/** Short enough that the meta title core builds from it stays within seo_title_limit, so the form opens unmarked. */
	const SHORT_TITLE = 'A title short enough to leave the meta title unmarked';

	/**
	 * @param array $columns the columns this news item is about; {@see Rows::news()} fills in the rest
	 * @return int the item's id
	 */
	public function haveNewsItem(array $columns)
	{
		return (int) $this->db()->haveInDatabase(self::TABLE, Rows::news($columns));
	}

	/**
	 * @param string $title
	 * @param string $metaDescription
	 * @return int the id of a published item the admin can edit, with an empty meta title
	 */
	public function haveEditableNewsItem($title = self::SHORT_TITLE, $metaDescription = '')
	{
		return $this->haveNewsItem(array(
			'news_title'            => $title,
			'news_body'             => 'fixture',
			'news_meta_description' => $metaDescription,
			'news_datestamp'        => time() - 3600,
			'news_author'           => 1,
		));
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
