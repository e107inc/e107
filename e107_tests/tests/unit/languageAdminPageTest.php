<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Language > Language-Packs > Download Pack, opened in a booted child whose gate answers with a list of packs: what the page says when the pack cannot be installed.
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
