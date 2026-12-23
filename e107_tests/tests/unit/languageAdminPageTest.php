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
 * The Language page, opened in a booted child: how Language-Packs lists the packs on offer, what its Download Pack says when a pack cannot be installed, and which tables Tables offers a language.
 */
class languageAdminPageTest extends \Test\Unit
{
	use \Test\GateDouble;
	use \Test\HtmlAttributes;

	const PAGE = 'e107_admin/language.php';

	/** The pack the list offers. */
	const PACK = 'Spanish';

	/** An address for the pack that {@see e_file::unzipGithubArchive()} refuses before any request, carrying characters that are markup in HTML. */
	const PACK_ADDRESS = 'https://127.0.0.1/e107translations/Spanish/archive/v2.3.1.zip?from=e107&for=<b>Spanish</b>';

	/** What the page says first when the pack could not be installed. */
	const LEAD = 'The language pack could not be installed.';

	/** Each row of the list that offers a pack, as an XPath query. */
	const OFFERED_ROW = "//form[@id='lancheck']//tr[td/span[@class='language-name']/a]";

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

	public function testEachPackOnOfferIsListedWithItsFieldsAsText()
	{
		$offered = array(
			'name'    => "Span'ish<b>name</b>",
			'infourl' => "https://github.com/e107translations/Spanish' data-from-list='infourl",
			'date'    => '2023-01-01<b>date</b>',
			'version' => '2.3.1<b>version</b>',
		);

		$page = $this->listedFrom(self::listOffering($offered));
		$rows = self::offeredRows($page);

		self::assertCount(1, $rows);
		self::assertSame(array('rel', 'href', 'title'), $this->attributesOf($page, self::OFFERED_ROW."/td/span[@class='language-name']/a/@*", true), 'the information link has to keep its own attributes only');
		self::assertSame($offered['infourl'], $rows[0]['href']);
		self::assertSame($offered['name'], $rows[0]['name']);
		self::assertSame($offered['date'], $rows[0]['date']);
		self::assertSame($offered['version'], $rows[0]['version']);
		self::assertSame($offered['name'], $rows[0]['download']['id'], 'the download button has to ask for the pack by its own name');
	}

	public function testAnInformationAddressThatCouldRunScriptIsNotLinked()
	{
		$rows = self::offeredRows($this->listedFrom(self::listOffering(array('infourl' => 'javascript:void(0)'))));

		self::assertCount(1, $rows);
		self::assertStringStartsNotWith('javascript:', strtolower(trim($rows[0]['href'])));
	}

	/**
	 * @param string $list the list of packs every request is answered with
	 * @return string Language > Language-Packs as a booted child printed it
	 */
	private function listedFrom($list)
	{
		return $this->openAdminPage(self::PAGE, 'mode=main&action=tools', '0', self::gateSeedAnswering($list), array('e_TOKEN' => 'token'));
	}

	/**
	 * @param string[] $fields the pack's attributes in the list by name, each over the pack's own
	 * @return string a list offering one pack
	 */
	private static function listOffering(array $fields)
	{
		$fields += array('name' => self::PACK, 'author' => 'Uno', 'infourl' => 'https://github.com/e107translations/'.self::PACK, 'tag' => 'v2.3.1', 'version' => '2.3.1', 'date' => '2023-01-01', 'compatibility' => '2.3.1', 'url' => self::PACK_ADDRESS);

		$attributes = '';

		foreach($fields as $name => $value)
		{
			$attributes .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'"';
		}

		return '<?xml version="1.0" encoding="utf-8"?><e107Language><language'.$attributes.' /></e107Language>';
	}

	/**
	 * @param string $page Language > Language-Packs as a booted child printed it
	 * @return array[] each pack on offer as the browser reads its row: the information link's href and text as name, the date and version cells' text, and the download button's query
	 */
	private static function offeredRows($page)
	{
		$rows = array();

		foreach(self::pageXPath($page)->query(self::OFFERED_ROW) as $row)
		{
			$links = $row->getElementsByTagName('a');
			$link = $links->item(0);
			$cells = $row->getElementsByTagName('td');
			parse_str((string) parse_url($links->item($links->length - 1)->getAttribute('href'), PHP_URL_QUERY), $download);

			$rows[] = array(
				'href'       => $link->getAttribute('href'),
				'name'       => $link->textContent,
				'date'       => $cells->item(1)->textContent,
				'version'    => trim($cells->item(2)->textContent),
				'download'   => $download,
			);
		}

		return $rows;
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
		return self::gateSeedAnswering(self::listOffering(array()));
	}
}
