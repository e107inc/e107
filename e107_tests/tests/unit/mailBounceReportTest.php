<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The report on a bounce test quotes the email that came back.
 */
class mailBounceReportTest extends \Test\Unit
{
	const MAILER = 'core/e107/singleton/e107Email';

	const EMAIL = "Received: from mail.example.test\r\nContent-type: text/plain\r\nX-Bounce-Test: true\r\nX-e107-id: <i>1</i>\r\n\r\n<h1>Heading</h1>\r\n";

	private $mailer;

	private $source;

	/** @var string|null */
	private $savedPageMD5;

	protected function _before()
	{
		defined('E107_BOUNCE_NO_AUTORUN') || define('E107_BOUNCE_NO_AUTORUN', true);
		ob_start();
		require_once(e_HANDLER.'bounce_handler.php');
		ob_end_clean();

		$this->mailer = e107::getRegistry(self::MAILER);
		$this->savedPageMD5 = e107::getCache()->CachePageMD5;
		$this->source = tempnam(sys_get_temp_dir(), 'bounce');
		file_put_contents($this->source, self::EMAIL);
	}

	protected function _after()
	{
		e107::setRegistry(self::MAILER, $this->mailer);
		e107::getCache()->CachePageMD5 = $this->savedPageMD5;
		unlink($this->source);
	}

	public function testTheReportQuotesTheEmailAsText()
	{
		$reports = array();
		e107::setRegistry(self::MAILER, $this->make('e107Email', array(
			'sendEmail' => function($to, $name, $eml) use (&$reports) { $reports[] = $eml['body']; return true; },
		)));

		$bounce = new e107Bounce();
		$bounce->setSource($this->source);
		$bounce->process();

		$this->assertCount(1, $reports);
		$this->assertStringContainsString('&lt;h1&gt;Heading&lt;/h1&gt;', $reports[0]);
		$this->assertStringNotContainsString('<h1>', $reports[0]);
		$this->assertStringNotContainsString('<i>', $reports[0]);
	}
}
