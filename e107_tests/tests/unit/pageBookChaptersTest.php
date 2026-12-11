<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A book's page, page.php?bk=, which lists the book's chapters in the Template layout chosen for the book.
 */
class pageBookChaptersTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** a book the sample database ships with no Template layout chosen */
	const BOOK = 1;

	public function testAVisitorSeesTheChaptersOfABookWithNoLayoutChosen()
	{
		$template = e107::getDb()->retrieve('page_chapters', 'chapter_template', 'chapter_id = '.self::BOOK.' AND chapter_parent = 0 AND chapter_visibility = 0');
		self::assertSame('', $template, 'This test needs a book everybody may see, with no Template layout chosen.');

		$seed = "\$_GET = array('bk' => '".self::BOOK."'); ";
		$page = $this->renderInBootedCli('page.php', $seed, self::buffered(), self::visitor() + array('e_ADMIN_AREA' => false, 'e_QUERY' => 'bk='.self::BOOK));

		self::assertStringContainsString("<ul class='page-chapters-list'>", $page, "the book's chapters have to be listed in the Default layout");
		self::assertStringNotContainsString('Chapter template not found', $page, 'a visitor must not be shown that the layout is missing');
	}
}
