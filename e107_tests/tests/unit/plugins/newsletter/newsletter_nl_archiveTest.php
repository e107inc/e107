<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Opens the newsletter archive in a child process as the CLI main admin.
 *
 * @group plugins
 * @see https://github.com/e107inc/e107/issues/6424
 */
class newsletter_nl_archiveTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\NewsletterRows;

	protected function _before()
	{
		$this->haveNewsletterTable();
	}

	protected function _after()
	{
		$this->dropNewsletterRows();
	}

	public function testTheArchiveWithNoQueryReadsNoActionAndSaysTheParameterIsInvalid()
	{
		$page = $this->openTheArchive('');

		self::assertStringContainsString('Invalid parameter defined', $page, "the archive never reached its answer:\n".$page);
		self::assertReadNoUndefinedVariable('action', $page, "the archive reads an action no query gave it:\n".$page);
	}

	public function testTheLinkToANewslettersArchiveReadsNoIssueSegment()
	{
		$newsletter = $this->haveNewsletter(0, array());

		$page = $this->openTheArchive('show.'.$newsletter);

		self::assertStringContainsString('No sent newsletters available.', $page, "the archive never reached the newsletter:\n".$page);
		self::assertReadNoMissingKey('2', $page, "the archive reads an issue segment its own link does not carry:\n".$page);
	}

	/**
	 * @param string $query the query string, as e_QUERY
	 * @return string everything the page wrote, diagnostics included
	 */
	private function openTheArchive($query)
	{
		return $this->renderInBootedCli('e107_plugins/newsletter/nl_archive.php', 'error_reporting(E_ALL); '.self::newsletterInstalled(), self::buffered(), array('e_QUERY' => $query));
	}
}
