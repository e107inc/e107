<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A book's page, page.php?bk=, which lists the book's chapters in the Template layout chosen for the book, or in Default when that layout is missing.
 */
class pageBookChaptersTest extends \Test\Unit
{
	/** a book the sample database ships with no Template layout chosen */
	const BOOK = 1;

	protected function _before()
	{
		$template = e107::getDb()->createQueryBuilder()
			->select('chapter_template')->from('page_chapters')
			->where('chapter_id', self::BOOK)->where('chapter_parent', 0)->where('chapter_visibility', '0')
			->fetchOne();
		self::assertSame('', $template, 'This test needs a book everybody may see, with no Template layout chosen.');
	}

	protected function _after()
	{
		$this->chooseLayout('');
	}

	/**
	 * @return array[] the layout chosen for the book, and what an administrator is told about it
	 */
	public function missingLayouts()
	{
		return array(
			'none chosen'         => array('', "The chapter template is empty. Reverting to 'default'."),
			'not in the template' => array('gone<b>', "The chapter template 'gone&lt;b&gt;' was not found. Reverting to 'default'."),
		);
	}

	/**
	 * @dataProvider missingLayouts
	 * @param string $layout
	 */
	public function testAVisitorSeesTheChaptersAndNothingAboutTheLayout($layout)
	{
		$this->chooseLayout($layout);

		$page = $this->bookPage(self::VISITOR);

		self::assertStringContainsString("<ul class='page-chapters-list'>", $page, "the book's chapters have to be listed in the Default layout");
		self::assertStringNotContainsString('chapter template', strtolower($page), 'a visitor must not be shown that the layout is missing');
	}

	/**
	 * @dataProvider missingLayouts
	 * @param string $layout
	 * @param string $note
	 */
	public function testAnAdministratorSeesTheChaptersAndIsToldAboutTheLayout($layout, $note)
	{
		$this->chooseLayout($layout);

		$page = $this->bookPage(array());

		self::assertStringContainsString("<ul class='page-chapters-list'>", $page, "the book's chapters have to be listed in the Default layout");
		self::assertSame(array('error'), $this->messageTypes($page, 'Admin Only Message: '.$note), "the administrator has to be told what is wrong with the layout:\n".$page);
	}

	/**
	 * @param string $layout
	 * @return void
	 */
	private function chooseLayout($layout)
	{
		e107::getDb()->createQueryBuilder()->update('page_chapters')->set('chapter_template', $layout)->where('chapter_id', self::BOOK)->execute();
	}

	/**
	 * @param array $user constants that make the reader somebody other than the main administrator
	 * @return string
	 */
	private function bookPage(array $user)
	{
		$seed = "\$_GET = array('bk' => '".self::BOOK."'); ";

		return $this->renderInBootedCli('page.php', $seed, self::BUFFERED, $user + array('e_ADMIN_AREA' => false, 'e_QUERY' => 'bk='.self::BOOK));
	}
}
