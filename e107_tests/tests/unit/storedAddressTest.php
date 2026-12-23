<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An email address prints as text in links, lists, forms, messages and mails, whether it is stored with its quotes and angle brackets encoded or as they were typed.
 */
class storedAddressTest extends \Test\Unit
{
	const STORED = '"<i>o\'neill</i>"@example.com';

	const PRINTED = '&quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com';

	/** @var array[] table => the column and value that find the row a test planted */
	private $planted = array();

	protected function _after()
	{
		foreach($this->planted as $table => $found)
		{
			e107::getDb()->createQueryBuilder()->delete($table)->where($found[0], $found[1])->execute();
		}

		$this->planted = array();
	}

	/**
	 * @dataProvider pagesThatOfferTheReadersOwnAddress
	 * @param string $script
	 * @param string $query
	 * @param array $constants
	 */
	public function testAPagePrintsTheReadersOwnAddressAsText($script, $query, array $constants = array())
	{
		$this->assertPrintsTheAddressAsText($this->openAdminPage($script, $query, '0', '', $constants + array('USEREMAIL' => self::STORED)));
		self::assertStringContainsString('jo@example.com', $this->openAdminPage($script, $query, '0', '', $constants + array('USEREMAIL' => 'jo@example.com')));
	}

	/**
	 * @return array
	 */
	public function pagesThatOfferTheReadersOwnAddress()
	{
		return array(
			'the test address of Preferences' => array('e107_admin/prefs.php', ''),
			'the test address of Mail'        => array('e107_admin/mailout.php', 'mode=prefs&action=prefs'),
			'the form for another site'       => array('e107_admin/db.php', 'mode=multisite', array('e_DEVELOPER' => true)),
		);
	}

	/**
	 * @dataProvider partsThatNameTheReadersOwnAddress
	 * @param string $php prints the part
	 */
	public function testAPartOfAPagePrintsTheReadersOwnAddressAsText($php)
	{
		$this->assertPrintsTheAddressAsText($this->outputOfBootedCli($php, self::BUFFERED, array('USEREMAIL' => self::STORED)));
		self::assertStringContainsString('jo@example.com', $this->outputOfBootedCli($php, self::BUFFERED, array('USEREMAIL' => 'jo@example.com')));
		self::assertStringContainsString('o&#039;neill@example.com', $this->outputOfBootedCli($php, self::BUFFERED, array('USEREMAIL' => 'o&#039;neill@example.com')));
	}

	/**
	 * @return array
	 */
	public function partsThatNameTheReadersOwnAddress()
	{
		$selected = "require_once(e_HANDLER.'mailout_admin_class.php'); e107::setRegistry('_mailout_admin', new mailoutAdminClass); \$part = \$recipients->showSelect(false, array('email_to' => 'self')); echo \$part[0]['html']; ";

		return array(
			'the address of the contact form'    => array("e107::coreLan('contact'); echo e107::getScBatch('contact')->sc_contact_email(); "),
			'the notice on the signup page'      => array("e107::coreLan('signup'); echo e107::getScBatch('signup')->sc_signup_adminoptions(); "),
			'the chosen recipients of a mail'    => array("e107::coreLan('mailout', true); require_once(e_HANDLER.'mailout_class.php'); \$recipients = new core_mailout; ".$selected),
			'the chosen members to mail'         => array("e107::coreLan('mailout', true); \$recipients = e107::getAddon('user', 'e_mailout'); ".$selected),
		);
	}

	/**
	 * @dataProvider storedForms
	 * @param string $address as it is stored
	 * @param string $printed
	 */
	public function testAnAddressLinkOrPlainAddressFromAShortcodePrintsAsText($address, $printed)
	{
		$tp = e107::getParser();
		$text = html_entity_decode($printed, ENT_QUOTES, 'UTF-8');

		self::assertSame($printed, $tp->parseTemplate('{EMAIL='.$address.'}', true));
		self::assertSame($text, $this->asRead($tp->parseTemplate('{EMAIL='.$address.'-link}', true)));

		$user = e107::getScBatch('user');
		$user->setVars(array('user_hideemail' => 0, 'user_email' => $address));
		self::assertSame($text, $this->asRead($user->sc_user_email_link()));
	}

	/**
	 * @dataProvider storedForms
	 * @param string $address as it is stored
	 * @param string $printed
	 */
	public function testAnAddressInAListPrintsAsALink($address, $printed)
	{
		$html = e107::getForm()->renderValue('contact', $address, array('type' => 'email', 'data' => 'str'));

		self::assertSame("<a href='mailto:".$printed."' title='".$printed."'>".$printed.'</a>', $html);
	}

	public function testAShortenedAddressInAListPrintsAsText()
	{
		$column = array('type' => 'email', 'data' => 'str', 'readParms' => array('truncate' => 12));

		self::assertSame("<a href='mailto:jo@example.com' title='jo@example.com'>jo@exampl...</a>", e107::getForm()->renderValue('contact', 'jo@example.com', $column));
		self::assertStringNotContainsString('<i>', e107::getForm()->renderValue('contact', self::STORED, $column));
	}

	/**
	 * @return array
	 */
	public function storedForms()
	{
		return array(
			'an ordinary address'             => array('jo@example.com', 'jo@example.com'),
			'an apostrophe as it was typed'   => array("o'neill@example.com", 'o&#039;neill@example.com'),
			'an apostrophe stored encoded'    => array('o&#039;neill@example.com', 'o&#039;neill@example.com'),
			'quotes and brackets as typed'    => array(self::STORED, self::PRINTED),
			'quotes and brackets encoded'     => array(self::PRINTED, self::PRINTED),
		);
	}

	public function testTheBanListPrintsAnAddressAsText()
	{
		$this->plant('banlist', 'banlist_ip', array('banlist_bantype' => -5, 'banlist_reason' => 'storedAddressTest', 'banlist_notes' => ''));

		$page = $this->openAdminPage('e107_admin/banlist.php', 'mode=main&action=list');

		$this->assertPrintsTheAddressAsText($page);
		self::assertStringNotContainsString("o'neill", $page);
	}

	/**
	 * @dataProvider storedForms
	 * @param string $address as it is stored
	 * @param string $printed
	 */
	public function testSavingTheBanFormAsItOpensKeepsTheAddress($address, $printed)
	{
		$id = $this->plant('banlist', 'banlist_ip', array('banlist_bantype' => -5, 'banlist_reason' => 'storedAddressTest', 'banlist_notes' => ''), $address);
		$this->planted['banlist'] = array('banlist_id', $id);
		$query = 'mode=main&action=edit&id='.$id;
		$page = $this->openAdminPage('e107_admin/banlist.php', $query);

		self::assertStringNotContainsString("<i>o'neill</i>", $page);
		self::assertSame(1, preg_match("#<input[^>]* name='banlist_ip'[^>]* value='([^'<>]*)'#", $page, $box));

		$post = array('banlist_ip' => html_entity_decode($box[1], ENT_QUOTES, 'UTF-8'), 'banlist_bantype' => '-5', 'banlist_reason' => 'storedAddressTest', 'banlist_notes' => '', 'etrigger_submit' => 'update');
		\Test\CoreTable::create('admin_history');

		try
		{
			$this->openAdminPage('e107_admin/banlist.php', $query, '0', '$_POST = '.var_export($post, true).'; ', array('ADMINID' => 1));
		}
		finally
		{
			\Test\CoreTable::drop('admin_history');
		}

		$saved = e107::getDb()->createQueryBuilder()->select('banlist_ip', 'banlist_admin')->from('banlist')->where('banlist_id', $id)->fetchRow();

		self::assertEquals(1, $saved['banlist_admin'], 'the form was not saved');
		self::assertSame($printed, e107::getParser()->attributeValue($saved['banlist_ip']));
	}

	/**
	 * @dataProvider pagesThatSendATestMail
	 * @param string $script
	 * @param string $query
	 */
	public function testTheMessageAfterATestMailNamesTheAddressAsText($script, $query)
	{
		$seed = "e107::getConfig()->set('mailer', 'sendmail')->set('bulkmailer', 'sendmail')->set('sendmail', '/bin/true'); ".
			"\$_POST = array('testemail' => 1, 'testtemplate' => 'textonly', 'testaddress' => ".var_export(self::STORED, true).'); ';

		$this->assertPrintsTheAddressAsText($this->openAdminPage($script, $query, '0', $seed, array('USEREMAIL' => 'jo@example.com')));
	}

	/**
	 * @return array
	 */
	public function pagesThatSendATestMail()
	{
		return array(
			'Preferences' => array('e107_admin/prefs.php', ''),
			'Mail'        => array('e107_admin/mailout.php', 'mode=prefs&action=prefs'),
		);
	}

	public function testTheMessageAboutAMailThatCouldNotBeSentNamesTheAddressAsText()
	{
		$mes = e107::getMessage();
		$mes->reset(false, false, true);

		e107::getEmail()->sendEmail('<i>o\'neill</i>', 'ann', array('body' => 'hello'));
		$shown = $mes->render();
		$mes->reset(false, false, true);

		self::assertStringContainsString('&lt;i&gt;o&#039;neill&lt;/i&gt;', $shown);
		self::assertStringNotContainsString('<i>', $shown);
	}

	public function testTheUploadListPrintsAnAddressAsText()
	{
		$this->plant('upload', 'upload_email', array('upload_name' => 'storedAddressTest', 'upload_file' => 'storedAddressTest.zip', 'upload_owner' => 'download', 'upload_datestamp' => time()));

		$this->assertPrintsTheAddressAsText($this->openAdminPage('e107_admin/upload.php', 'mode=main&action=list', '0', $this->showing('upload', array('upload_id', 'upload_email'))));
	}

	public function testTheRecipientListPrintsAnAddressAsText()
	{
		$this->plant('mail_recipients', 'mail_recipient_email', array('mail_recipient_name' => 'storedAddressTest', 'mail_detail_id' => 0, 'mail_status' => 0));

		$this->assertPrintsTheAddressAsText($this->openAdminPage('e107_admin/mailout.php', 'mode=recipients&action=list'));
	}

	public function testTheMailListPrintsTheSenderAsText()
	{
		$other = e107::serialize(array('mail_sender_name' => self::STORED, 'mail_sender_email' => self::STORED, 'mail_copy_to' => self::STORED, 'mail_bcopy_to' => self::STORED), 'json');
		$this->plant('mail_content', 'mail_title', array('mail_other' => $other, 'mail_content_status' => 20, 'mail_subject' => 'storedAddressTest', 'mail_body' => ''), 'storedAddressTest');

		$page = $this->openAdminPage('e107_admin/mailout.php', 'mode=main&action=list', '0', $this->showing('mail_content', array('mail_title', 'mail_sender_name', 'mail_sender_email', 'mail_copy_to', 'mail_bcopy_to')));

		$this->assertPrintsTheAddressAsText($page);
		self::assertSame(4, substr_count($page, '>'.self::PRINTED.'<') + preg_match_all('#>\s+'.preg_quote(self::PRINTED, '#').'\s+<#', $page));
	}

	public function testSubmittedNewsKeepsAMembersAddressAsText()
	{
		$this->planted['submitnews'] = array('submitnews_title', 'storedAddressTest');
		$post = array('submitnews_submit' => 1, 'submitnews_title' => 'storedAddressTest', 'submitnews_item' => 'item', 'cat_id' => 1, 'submitnews_keywords' => '', 'submitnews_description' => '', 'submitnews_summary' => '', 'submitnews_media' => array());

		$this->renderInBootedCli('submitnews.php', "e107::getConfig()->set('subnews_class', 0); \$_POST = ".var_export($post, true).'; ', self::BUFFERED, array('USEREMAIL' => self::STORED));

		self::assertSame(self::PRINTED, e107::getDb()->createQueryBuilder()->select('submitnews_email')->from('submitnews')->where('submitnews_title', 'storedAddressTest')->fetchOne());
	}

	/**
	 * @param string $table
	 * @param string $column the one that gets $value
	 * @param array $row the other columns
	 * @param string $value
	 * @return int
	 */
	private function plant($table, $column, array $row, $value = self::STORED)
	{
		$this->planted[$table] = array($column, $value);

		$id = e107::getDb()->createQueryBuilder()->insert($table)->insertGetId(array($column => $value) + $row);

		self::assertNotEmpty($id, 'the row was not stored');

		return $id;
	}

	/**
	 * @param string $table
	 * @param string[] $columns
	 * @return string PHP that has the administrator's list of $table show $columns
	 */
	private function showing($table, array $columns)
	{
		return "e107::getUser()->getConfig()->set('admin_cols_".$table."', ".var_export($columns, true)."); ";
	}

	/**
	 * @param string $html
	 * @return string the text a browser shows for it, or '' when an element is in it
	 */
	private function asRead($html)
	{
		$document = new DOMDocument();
		$document->loadHTML('<?xml encoding="UTF-8"><p>'.$html.'</p>', LIBXML_NOERROR | LIBXML_NOWARNING);
		$paragraph = $document->getElementsByTagName('p')->item(0);

		return $paragraph->getElementsByTagName('*')->length ? '' : $paragraph->textContent;
	}

	/**
	 * @param string $page
	 */
	private function assertPrintsTheAddressAsText($page)
	{
		self::assertStringNotContainsString("<i>o'neill</i>", $page);
		self::assertStringContainsString(self::PRINTED, $page);
	}
}
