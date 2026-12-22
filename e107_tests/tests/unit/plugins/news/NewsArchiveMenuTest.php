<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A theme's news archive template renders core shortcodes in every part, and the values put into it stay as they were.
 */
class NewsArchiveMenuTest extends \Codeception\Test\Unit
{
	use \Test\NewsRows;

	const THEME_TEMPLATE_REGISTRY = 'plugin/news/templates/news_menu/ext';

	/** @var mixed */
	private $foundTemplate;

	/** @var array the parser's thumbnail width, height and crop */
	private $foundSize;

	protected function _before()
	{
		$this->foundTemplate = e107::getRegistry(self::THEME_TEMPLATE_REGISTRY);
		$this->foundSize = array(e107::getParser()->thumbWidth(), e107::getParser()->thumbHeight(), e107::getParser()->thumbCrop());
	}

	protected function _after()
	{
		e107::getParser()->setThumbSize($this->foundSize[0], $this->foundSize[1], $this->foundSize[2]);
		e107::setRegistry(self::THEME_TEMPLATE_REGISTRY, $this->foundTemplate);
		$this->removeNewsItems();
	}

	/**
	 * @return array[] the part of the template
	 */
	public function parts()
	{
		return array(
			'start'       => array('start'),
			'year start'  => array('year_start'),
			'month start' => array('month_start'),
			'item'        => array('item'),
			'month end'   => array('month_end'),
			'year end'    => array('year_end'),
			'end'         => array('end'),
		);
	}

	/**
	 * @dataProvider parts
	 * @param string $part
	 */
	public function testEveryPartOfTheTemplateRendersCoreShortcodes($part)
	{
		$this->haveNewsItem('NewsArchiveMenuTest');

		$this->assertStringContainsString('<i>'.SITENAME.'</i>', $this->render(array($part => '<i>{SITENAME}</i>')));
	}

	public function testATitleIsPrintedAsTextInAnItemThatRendersCoreShortcodes()
	{
		$title = uniqid('NewsArchiveMenuTest', false).' {SITENAME} {ITEM_URL}';
		$this->haveNewsItem($title, array('news_author' => 0));

		$this->assertStringContainsString('<i>'.SITENAME.'</i>'.$title.'</li>', $this->render(array('item' => '<li><i>{SITENAME}</i>{ITEM_TITLE}</li>')));
	}

	public function testAnImageSizeSetInTheStartAppliesToTheItems()
	{
		$this->haveNewsItem('NewsArchiveMenuTest');

		$this->assertStringContainsString("width='321'", $this->render(array('start' => '{SETIMAGE: w=321&h=123}', 'item' => '{USER_AVATAR=1}')));
	}

	public function testCoresOwnTemplateListsAnItemUnderItsYearAndMonth()
	{
		$title = uniqid('NewsArchiveMenuTest', false);
		$id = $this->haveNewsItem($title, array('news_sef' => 'archived', 'news_datestamp' => mktime(12, 0, 0, 3, 15, 1999)));
		$url = e107::getUrl()->create('news/view/item', array('news_id' => $id, 'news_sef' => 'archived', 'news_title' => $title));

		e107::setRegistry(self::THEME_TEMPLATE_REGISTRY, null);
		$menu = preg_replace('/\s+/', ' ', e107::getMenu()->renderMenu('news', 'news_archive_menu', '', true));

		$this->assertStringContainsString("<li class='list-group-item' > <a class='e-expandit ' href='#news-archive-1999' style='display:block'>1999</a>"
			." <ul id='news-archive-1999' class='news-archive-menu-months' style='display:none'>"
			." <li> <a class='e-expandit' href='#news-archive-1999-3'>".e107::getDate()->terms()[3]."</a>"
			." <ul id='news-archive-1999-3' class='news-archive-menu-items' style='display:none'>"
			." <li><a href='".$url."'>".$title."</a></li> </ul></li></ul></li>", $menu);
	}

	/**
	 * @param string[] $template the parts the theme's archive template fills, the others being empty
	 * @return string the menu
	 */
	private function render(array $template)
	{
		$empty = array_fill_keys(array_column($this->parts(), 0), '');
		e107::setRegistry(self::THEME_TEMPLATE_REGISTRY, array('archive' => array_merge($empty, $template)));

		return e107::getMenu()->renderMenu('news', 'news_archive_menu', '', true);
	}
}
