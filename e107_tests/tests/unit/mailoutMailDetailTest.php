<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The rows {@see mailoutAdminClass::showMailDetail()} draws about a mail, as on the send confirmation.
 */
class mailoutMailDetailTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	public function testTheConfirmationShowsTheStoredTitleAndSubjectAsText()
	{
		$rows = $this->sendDetail('<b title=&quot;x onmouseover=mailtitle y&quot;>t</b>', '<i title=&quot;x onfocus=mailsubject y&quot;>s</i>');

		self::assertSame(array(), $this->handlerAttributes($rows), 'a stored title or subject became markup of the confirmation: '.$rows);
		self::assertStringContainsString('<td>&lt;b title=&quot;x onmouseover=mailtitle y&quot;&gt;t&lt;/b&gt;</td>', $rows);

		$plain = $this->sendDetail('Tom&#039;s news &amp; more', 'Issue 7');
		self::assertStringContainsString('<td>Tom&#039;s news &amp; more</td>', $plain, 'a plain title must print as before');
		self::assertStringContainsString('<td>Issue 7</td>', $plain, 'a plain subject must print as before');
	}

	/**
	 * @param string $title mail_title as stored
	 * @param string $subject mail_subject as stored
	 * @return string the send confirmation's rows about the mail
	 */
	private function sendDetail($title, $subject)
	{
		require_once(e_HANDLER.'mailout_admin_class.php');

		$mail = array(
			'mail_source_id'  => 7,
			'mail_title'      => $title,
			'mail_subject'    => $subject,
			'mail_body'       => 'body',
			'mail_send_style' => 'textonly',
		);

		$admin = new mailoutAdminClass();

		return $admin->showMailDetail($mail, 'send');
	}
}
