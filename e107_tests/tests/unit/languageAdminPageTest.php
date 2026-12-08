<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Language > Language-Packs > Download Pack, opened in a booted child whose list of packs comes from the test: what the page says when the pack cannot be installed.
 */
class languageAdminPageTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const PAGE = 'e107_admin/language.php';

	/** The pack the list offers. */
	const PACK = 'Spanish';

	/** An address for the pack that {@see e_file::unzipGithubArchive()} refuses before any request, carrying characters that are markup in HTML. */
	const PACK_ADDRESS = 'https://127.0.0.1/e107translations/Spanish/archive/v2.3.1.zip?from=e107&for=<b>Spanish</b>';

	/** What the page says first when the pack could not be installed. */
	const LEAD = 'The language pack could not be installed.';

	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testAPackThatCannotBeInstalledIsReportedInOneErrorWithTheReasonAsTheFileHandlerWroteIt()
	{
		$fl = e107::getFile();
		self::assertFalse($fl->unzipGithubArchive(self::PACK_ADDRESS), 'the control: the pack cannot be installed from this address');
		$reason = $fl->getErrorMessage();
		self::assertNotEmpty($reason, 'the control: the file handler says why');

		$get = array('mode' => 'main', 'action' => 'download', 'id' => self::PACK);
		putenv('QUERY_STRING='.http_build_query($get));

		$seed = '$_GET = '.var_export($get + array('e-token' => 'token'), true).'; ';
		$seed .= "e107::getUser()->setData(e107::getDb()->retrieve('user', '*', 'user_id = 1')); ";

		$page = $this->renderInBootedCli(self::PAGE, $seed.self::packOnOffer(), self::buffered(), self::adminTheme() + array('e_ADMIN_AREA' => true));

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

	/**
	 * @return string PHP after which the shared XML handler reads a list offering the pack wherever it is asked to fetch one
	 */
	private static function packOnOffer()
	{
		$list = '<?xml version="1.0" encoding="utf-8"?><e107Language>'
			.'<language name="'.self::PACK.'" author="Uno" infourl="https://github.com/e107translations/'.self::PACK.'" tag="v2.3.1" version="2.3.1" date="2023-01-01" compatibility="2.3.1" url="'.htmlspecialchars(self::PACK_ADDRESS, ENT_QUOTES, 'UTF-8').'" />'
			.'</e107Language>';

		return 'class e107_tests_pack_list extends xmlClass { public function getRemoteFile($address, $timeout = 10, $postData = null) { return $this->xmlFileContents = '.var_export($list, true).'; } } '
			."e107::setRegistry('core/e107/singleton/xmlClass', new e107_tests_pack_list()); ";
	}
}
