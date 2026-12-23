<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\User\AccountSessions;

/**
 * The Language page, opened in a booted child: what Language-Packs > Download Pack says when the pack cannot be installed, and which tables Tables offers a language.
 */
class languageAdminPageTest extends \Test\Unit
{
	use \Test\GateDouble;

	const PAGE = 'e107_admin/language.php';

	/** The pack the list offers. */
	const PACK = 'Spanish';

	/** An address for the pack that {@see e_file::unzipGithubArchive()} refuses before any request, carrying characters that are markup in HTML. */
	const PACK_ADDRESS = 'https://127.0.0.1/e107translations/Spanish/archive/v2.3.1.zip?from=e107&for=<b>Spanish</b>';

	/** What the page says first when the pack could not be installed. */
	const LEAD = 'The language pack could not be installed.';

	public function testAPackThatCannotBeInstalledIsReportedInOneErrorWithTheReasonAsTheFileHandlerWroteIt()
	{
		$fl = e107::getFile();
		self::assertFalse($fl->unzipGithubArchive(self::PACK_ADDRESS), 'the control: the pack cannot be installed from this address');
		$reason = $fl->getErrorMessage();
		self::assertNotEmpty($reason, 'the control: the file handler says why');

		$page = $this->openAdminPage(self::PAGE, 'mode=main&action=download&id='.self::PACK, '0', self::packOnOffer()."\$_GET['e-token'] = 'token'; ");

		$errors = array();

		foreach(self::messageBoxes($page) as $box)
		{
			if($box[0] === 'error')
			{
				$errors[] = html_entity_decode(strip_tags($box[1]), ENT_QUOTES, 'UTF-8');
			}
		}

		self::assertCount(1, $errors, "the page has to say in one error that the pack was not installed:\n".$page);
		self::assertStringContainsString(self::LEAD, $errors[0]);
		self::assertStringContainsString($reason, $errors[0], 'the reason has to read as the file handler wrote it');
	}

	public function testTheRecordOfSignedInSessionsIsNotOfferedAsALanguageTable()
	{
		$page = $this->withSignedInSessions(false, function ()
		{
			return $this->openTables(self::PACK);
		});

		self::assertStringContainsString("name='news'", $page, 'the control: the page offers the tables a language can have');
		self::assertStringNotContainsString("name='".AccountSessions::TABLE."'", $page);
	}

	public function testOneLanguagesCopyOfTheRecordOfSignedInSessionsOffersNoneToAnother()
	{
		$page = $this->withSignedInSessions(true, function ()
		{
			return $this->openTables('German');
		});

		self::assertStringContainsString("name='news'", $page, 'the control: the page offers the tables a language can have');
		self::assertStringNotContainsString("name='".AccountSessions::TABLE."'", $page);
	}

	public function testALanguagesCopyOfTheRecordOfSignedInSessionsIsListedToBeUnticked()
	{
		$page = $this->withSignedInSessions(true, function ()
		{
			return $this->openTables(self::PACK);
		});

		self::assertMatchesRegularExpression("/name='".AccountSessions::TABLE."' value='1'\s+checked=/", $page);
	}

	/**
	 * @dataProvider removals
	 * @param array $post
	 */
	public function testALanguagesCopyOfTheRecordOfSignedInSessionsCanBeRemoved(array $post)
	{
		$left = $this->withSignedInSessions(true, function () use ($post)
		{
			$db = e107::getDb();
			$db->resetTableList();
			self::assertTrue($db->isTable(AccountSessions::TABLE, self::PACK), 'the control: the language has a copy');

			$this->openAdminPage(self::PAGE, 'mode=main&action=db', '0', '$_POST = '.var_export($post, true).'; ');
			$db->resetTableList();

			return $db->isTable(AccountSessions::TABLE, self::PACK);
		});

		self::assertFalse($left);
	}

	/**
	 * @return array[]
	 */
	public function removals()
	{
		return array(
			'unticked, with the unticked tables deleted' => array(array('language' => self::PACK, 'create_tables' => '1', 'remove' => '1')),
			'with all of the language\'s tables'         => array(array('lang_choices' => self::PACK, 'del_existing' => '1')),
		);
	}

	/**
	 * @param string $language
	 * @return string Tables, opened for the language
	 */
	private function openTables($language)
	{
		return $this->openAdminPage(self::PAGE, 'mode=main&action=db&sub=edit&lan='.$language, '0');
	}

	/**
	 * @param bool $copied whether {@see languageAdminPageTest::PACK} has its own copy of the record of signed-in sessions
	 * @param callable $then what to do while the site has the record
	 * @return mixed what $then returns
	 */
	private function withSignedInSessions($copied, $then)
	{
		$db = e107::getDb();
		$copy = 'lan_'.strtolower(self::PACK).'_'.AccountSessions::TABLE;

		\Test\CoreTable::create(AccountSessions::TABLE);

		try
		{
			if($copied)
			{
				$db->copyTable(AccountSessions::TABLE, $copy, true);
			}

			return $then();
		}
		finally
		{
			\Test\CoreTable::drop($copy);
			\Test\CoreTable::drop(AccountSessions::TABLE);
			$db->resetTableList();
		}
	}

	/**
	 * @return string PHP giving the child a gate whose transport answers every request with a list offering the pack
	 */
	private static function packOnOffer()
	{
		return self::gateSeedAnswering('<?xml version="1.0" encoding="utf-8"?><e107Language>'
			.'<language name="'.self::PACK.'" author="Uno" infourl="https://github.com/e107translations/'.self::PACK.'" tag="v2.3.1" version="2.3.1" date="2023-01-01" compatibility="2.3.1" url="'.htmlspecialchars(self::PACK_ADDRESS, ENT_QUOTES, 'UTF-8').'" />'
			.'</e107Language>');
	}
}
