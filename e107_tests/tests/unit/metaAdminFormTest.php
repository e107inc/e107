<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The copyright and author fields of the Meta Tags page show what was saved in them.
 */
class metaAdminFormTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const COPYRIGHT = 'He said "hi" & <b>left</b>';

	const AUTHOR = "O'Brien \"the author\" <i>x</i>";

	public function testEachFieldHoldsTheSavedValue()
	{
		$page = $this->page(self::COPYRIGHT, self::AUTHOR);

		$this->assertSame(array(self::COPYRIGHT), $this->attributesOf($page, "//input[@name='meta_copyright']/@value"));
		$this->assertSame(array(self::AUTHOR), $this->attributesOf($page, "//input[@name='meta_author']/@value"));
	}

	public function testAPlainValuePrintsAsBefore()
	{
		$page = $this->page('e107 Inc', 'Jane Doe');

		$this->assertStringContainsString("name='meta_copyright' value=\"e107 Inc\" />", $page);
		$this->assertStringContainsString("name='meta_author' value=\"Jane Doe\" />", $page);
	}

	/**
	 * @param string $copyright
	 * @param string $author
	 * @return string the Meta Tags page as served
	 */
	private function page($copyright, $author)
	{
		$seed = "define('SEP', ' &raquo; '); ";
		$seed .= "e107::getUser()->setData(e107::getDb()->createQueryBuilder()->select('*')->from('user')->where('user_id', 1)->fetchRow()); ";
		$seed .= "e107::getConfig()->setPref('meta_copyright/'.e_LANGUAGE, ".var_export($copyright, true)."); ";
		$seed .= "e107::getConfig()->setPref('meta_author/'.e_LANGUAGE, ".var_export($author, true)."); ";

		$page = $this->renderInBootedCli('e107_admin/meta.php', $seed, self::BUFFERED, array('e_ADMIN_AREA' => true));

		$this->assertStringContainsString("id='core-meta-settings'", $page, "the page printed no Meta Tags form:\n".$page);

		return $page;
	}
}
