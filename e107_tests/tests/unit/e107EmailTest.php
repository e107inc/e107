<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107.org
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */


	class e107EmailTest extends \Codeception\Test\Unit
	{
		use \Test\ScratchFiles;

		/** @var e107Email */
		protected $eml;

		private $server = array();

		protected function _before()
		{

			try
			{
				$this->eml = $this->make('e107Email');
			}
			catch(Exception $e)
			{
				$this::fail("Couldn't load e107Email object");
			}


			$this->eml->__construct();
			$this->eml->Mailer = "smtp";
		}

		protected function _after()
		{
			$this->removeScratch();
		}


		public function testArraySet()
		{
			$eml = array(
					'subject' 		=> "[URGENT EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "",
					'html'			=> true,
					'priority'      => 1,
					'template'		=> 'default',
					'body'			=> "This is the body text",
					'cc'            => ''
				);

			$this->eml->arraySet($eml);

			$this::assertStringContainsString("noreply@test.com", $this->eml->From);
			$this::assertStringContainsString("Test Person", $this->eml->FromName);
			$this::assertStringContainsString("e107: [URGENT EXAMPLE] ", $this->eml->Subject);
			$this::assertStringContainsString("This is the body text", $this->eml->Body);
			$this::assertStringContainsString("<h4 class='sitename'><a href='", $this->eml->Body);
			$this::assertStringNotContainsString('{MEDIA1}', $this->eml->Body);
		}

		public function testArraySetCC()
		{
			$eml = array(
					'subject' 		=> "[CC EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "",
					'html'			=> true,
					'priority'      => 1,
					'template'		=> 'default',
					'body'			=> "This is the body text",
					'cc'            => 'email1@example.com,email2@example.com,email3@example.com'
				);

			$this->eml->Mailer = 'mail';

			$this->eml->arraySet($eml);
			$result = $this->eml->getCcAddresses();

			$this::assertIsArray($result);
			$this::assertNotEmpty($result, 'CC Array is empty' );;
			$this::assertEquals('email1@example.com', $result[0][0]);
			$this::assertEquals('email2@example.com', $result[1][0]);
			$this::assertEquals('email3@example.com', $result[2][0]);

		}

		/**
		 * Test using a custom template passed directly.
		 * @return void
		 */
		public function testArraySetInlineTemplate()
		{
			$eml = array(
					'subject' 		=> "[CUSTOM TEMPLATE EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "",
					'html'			=> true,
					'priority'      => 1,
					'template'		=> ['subject'=>'{SUBJECT}', 'header'=>'<html lang="en"><body>', 'body'=>'<div><span>{NAME}</span> <small>{DATE}</small></div><div>{BODY}</div>', 'footer'=>'</body></html>'],
					'body'			=> "This is the body text",
					'cc'            => '',
					'shortcodes'    => [
						'NAME'  => "TestName",
						'DATE'  => 'Jan 1st, 2020'
					],
				);

			$this->eml->arraySet($eml);

			$this::assertStringContainsString("noreply@test.com", $this->eml->From);
			$this::assertStringContainsString("Test Person", $this->eml->FromName);
			$this::assertStringContainsString("[CUSTOM TEMPLATE EXAMPLE]", $this->eml->Subject);

			$this::assertStringContainsString('<html lang="en"><body>', $this->eml->Body);

			$this::assertStringContainsString('<div><span>TestName</span> <small>Jan 1st, 2020</small></div><div>This is the body text</div>', $this->eml->Body);
			$this::assertStringNotContainsString('{MEDIA1}', $this->eml->Body);
		}

		public function testPreviewThemeShortcodeNamesTheSiteTheme()
		{
			$siteTheme = e107::getPref('sitetheme');
			$this::assertNotEmpty($siteTheme);

			$eml = array(
					'subject' 		=> "[THEME SHORTCODE EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'html'			=> true,
					'template'		=> ['subject'=>'{SUBJECT}', 'header'=>'<html lang="en"><body><img src="{THEME}images/logo.png" alt="" />', 'body'=>'<div>{BODY}</div>', 'footer'=>'</body></html>'],
					'body'			=> "This is the body text",
				);

			$result = $this->eml->preview($eml);

			$this::assertStringContainsString('src="'.e_THEME_ABS.$siteTheme.'/images/logo.png"', $result);
		}


		public function testAMailKeepsOneTabBetweenAnyTwoOtherCharacters()
		{
			$characters = array_map('chr', array_merge(array(0, 11), range(33, 126)));

			foreach($characters as $left)
			{
				$typed = $kept = '';

				foreach($characters as $right)
				{
					$typed .= "\n".$left."\t".$right."\n".$left."\t\t\t".$right;
					$kept .= str_repeat("\n".$left.($left === '>' ? '' : "\t").$right, 2);
				}

				$this->eml->makeBody('<p>x</p><style>'.$typed.'</style>', true);

				$this::assertSame('<p>x</p><style>'.$kept.'</style>', str_replace("\r\n", "\n", $this->eml->Body), 'after chr('.ord($left).')');
			}
		}

		public function testAMailLosesATabBesideASpaceOrALineBreak()
		{
			foreach(array(' ', "\n", "\r", "\f") as $space)
			{
				$this->eml->makeBody("<p>one".$space."\t\ttwo\t\t".$space."three\t".$space."\tfour</p>", true);

				$this::assertStringNotContainsString("\t", $this->eml->Body);
				$this::assertSame('<p>one two three four</p>', preg_replace('~\s+~', ' ', $this->eml->Body));
			}
		}

		public function testAMailLosesTheTabsItIsIndentedWith()
		{
			$html = "<table>\n\t\t<tr>\t<td class=\"x\"\n\t\tid=\"y\">one \ttwo\t three</td>\t\n\t</tr>\n\n\t</table>";

			$this::assertStringContainsString('<div>'.str_replace("\t", '', $html).'</div>', str_replace("\r\n", "\n", $this->previewOf($html)));
		}

		public function testAMailLosesEveryTabOfTheTemplatesOfE107()
		{
			$mails = array();

			foreach(array_keys(e107::getCoreTemplate('email')) as $template)
			{
				$mails[$template] = $this->eml->preview(array('subject' => 'x', 'body' => '<p>one</p>', 'template' => $template));
			}

			$this::assertStringContainsString("class='sitename'", $mails['default']);
			$this::assertStringNotContainsString("\t", implode('', $mails));
		}

		public function testAPlainTextMailKeepsATabBetweenTwoWords()
		{
			$this->eml->makeBody("\tone\ttwo\n\tthree\t\tfour \tfive", false);

			$this::assertSame("one\ttwo\nthree\tfour five", $this->eml->Body);
		}

		/**
		 * @return array
		 */
		public function placeholdersThatHoldMarkupApart()
		{
			return array(
				'end of a comment'               => array('<!-- -{e_CORE}-> <b>x</b> -->'),
				'end of a comment, >'            => array('<!-- --{e_SYSTEM}> <b>x</b> -->'),
				'an end tag'                     => array('<iframe></i{e_HANDLER}frame><b>x</b></iframe>'),
				'an end tag, before an address'  => array('<iframe></iframe{e_IMAGE}><b>x</b></iframe>'),
				'an address'                     => array('<a href="java{e_CORE}script:x">s</a>'),
				'an address, from its start'     => array('<a href="{e_CORE}javascript:x">s</a>'),
				'a start tag'                    => array('<p>x</p> <{e_CORE}b>x'),
				'text'                           => array('<p>{e_IMAGE}logo.png</p>'),
			);
		}

		/**
		 * @dataProvider placeholdersThatHoldMarkupApart
		 * @param string $html
		 */
		public function testPreviewKeepsAPlaceholderThatHoldsMarkupApart($html)
		{
			$this::assertStringContainsString('<div>'.$html.'</div>', $this->previewOf($html));
		}

		public function testPreviewWritesTheAddressesOfPlaceholders()
		{
			$this::assertStringContainsString('<img src="'.e_IMAGE_ABS.'logo.png" alt="" />', $this->previewOf('<img src="{e_IMAGE}logo.png" alt="" />'));
			$this::assertStringContainsString("<a href='".e_PLUGIN_ABS."x/x.php'>", $this->previewOf("<a href='{e_PLUGIN}x/x.php'>x</a>"));
			$this::assertStringContainsString('url('.e_IMAGE_ABS.'logo.png)', $this->previewOf('<p style="background:url({e_IMAGE}logo.png)">x</p>'));
			$this::assertStringContainsString('url(&quot;'.e_IMAGE_ABS.'logo.png&quot;)', $this->previewOf('<p style="background:url(&quot;{e_IMAGE}logo.png&quot;)">x</p>'));
		}

		public function testAMailReadsItsTextAsThePageDoes()
		{
			$this->eml->MsgHTML('<p>a</p><!--><i title=&quot;b&quot;>c</i>--><b>d</b>');
			self::assertSame('<p>a</p><!--&#62;&lt;i title=&quot;b&quot;&#62;c&lt;/i&#62;--><b>d</b>', $this->eml->Body);

			$outlook = '<!--[if mso]><p>a</p><![endif]--><p title="b">c</p>';
			$this->eml->MsgHTML($outlook);
			self::assertSame($outlook, $this->eml->Body);
		}

		public function testMsgHTMLKeepsAPlaceholderWithoutAnAddress()
		{
			$this->eml->MsgHTML('<iframe><img src="</i{e_CORE}frame "></iframe><img src="{e_IMAGE}none/{e_SYSTEM}x.png">');

			$this::assertStringContainsString('<img src="</i{e_CORE}frame ">', $this->eml->Body);
			$this::assertStringContainsString('<img src="'.SITEURLBASE.e_IMAGE_ABS.'none/{e_SYSTEM}x.png">', $this->eml->Body);
		}

		/**
		 * @param string $body
		 * @return string
		 */
		private function previewOf($body)
		{
			return $this->eml->preview(array(
				'subject'      => 'x',
				'sender_email' => 'noreply@test.com',
				'sender_name'  => 'Test Person',
				'html'         => true,
				'template'     => array('subject' => '{SUBJECT}', 'header' => '<html lang="en"><body>', 'body' => '<div>{BODY}</div>', 'footer' => '</body></html>'),
				'body'         => $body,
			));
		}

		/**
		 * @return array
		 */
		public function placeholdersThatHoldText()
		{
			return array(
				'user name'    => array('USERNAME'),
				'display name' => array('DISPLAYNAME'),
				'login name'   => array('LOGINNAME'),
				'address'      => array('EMAIL'),
				'homepage'     => array('USERURL'),
				'password'     => array('PASSWORD'),
			);
		}

		/**
		 * @dataProvider placeholdersThatHoldText
		 * @param string $placeholder
		 */
		public function testAMailShowsWhatItSaysAboutItsRecipientAsText($placeholder)
		{
			$typed = "<em class='x'>Ann</em> O'Neill & \"Bob\"";
			$this->mailWith($placeholder, $typed);

			$this::assertStringContainsString('<p title="&lt;em class=&#039;x&#039;&gt;Ann&lt;/em&gt; O&#039;Neill & &quot;Bob&quot;">&lt;em class=\'x\'&gt;Ann&lt;/em&gt; O\'Neill & "Bob"</p>', $this->eml->Body);
			$this::assertSame('To '.$typed, $this->eml->Subject);
			$this::assertStringContainsString($typed, $this->eml->AltBody);
		}

		/**
		 * @return array the value as an account stores it, and as a mail has always written it
		 */
		public function ordinaryRecipientData()
		{
			return array(
				'a plain name'                 => array('Ann', 'Ann'),
				'an apostrophe, as typed'      => array("O'Neill", "O'Neill"),
				'an apostrophe, encoded'       => array('O&#039;Neill', "O'Neill"),
				'an ampersand, as typed'       => array('Ann & Bob', 'Ann & Bob'),
				'an ampersand, encoded'        => array('Ann &amp; Bob', 'Ann & Bob'),
				'quotation marks, as typed'    => array('Ann "Annie" Bell', 'Ann "Annie" Bell'),
				'quotation marks, encoded'     => array('Ann &quot;Annie&quot; Bell', 'Ann "Annie" Bell'),
				'an accent and an emoji'       => array("Zo\xc3\xab \xf0\x9f\x98\x80", "Zo\xc3\xab \xf0\x9f\x98\x80"),
				'angle brackets, encoded'      => array('&lt;Ann&gt;', '&lt;Ann&gt;'),
				'a dollar sign and a backslash' => array('Ann $1 \\0', 'Ann $1 \\0'),
				'an address'                   => array("o'neill+news@example.com", "o'neill+news@example.com"),
				'a homepage'                   => array('https://example.com/?a=1&b=2', 'https://example.com/?a=1&b=2'),
				'nothing'                      => array('', ''),
			);
		}

		/**
		 * @dataProvider ordinaryRecipientData
		 * @param string $stored
		 * @param string $mailed
		 */
		public function testAMailWritesAnOrdinaryNameAsItAlwaysHas($stored, $mailed)
		{
			$this->mailWith('USERNAME', $stored);

			$this::assertStringContainsString('>'.$mailed.'</p>', $this->eml->Body);
		}

		public function testAPlainTextMailTakesARecipientsDataAsItIs()
		{
			$this->mailWith('EMAIL', "o'neill&co@example.com", false);

			$this::assertStringContainsString("o'neill&co@example.com", $this->eml->Body);
			$this::assertStringNotContainsString('<p', $this->eml->Body);
		}

		public function testAMailShowsItsSubjectAsTextInItsBody()
		{
			$this->eml->arraySet($this->mailOf(array('title' => '{SUBJECT}'), array('subject' => 'Private message from <em>Ann</em>')));

			$this::assertStringContainsString('<title>Private message from &lt;em&gt;Ann&lt;/em&gt;</title>', $this->eml->Body);
			$this::assertSame('To Private message from <em>Ann</em>', $this->eml->Subject);
		}

		public function testAMailKeepsTheMarkupOfItsOtherPlaceholders()
		{
			$link = '<a href="https://example.com/?a=1">https://example.com/?a=1</a>';

			foreach(array('ACTIVATION_LINK', 'SITEURL', 'NAME') as $placeholder)
			{
				$this->eml->arraySet($this->mailOf(array('body' => '<p>{'.$placeholder.'}</p>'), array('shortcodes' => array($placeholder => $link))));

				$this::assertStringContainsString('<p>'.$link.'</p>', $this->eml->Body, $placeholder);
			}
		}

		public function testAMailNamesTheAddressItWasSentToAsText()
		{
			$rest = ". If you don't want to receive these emails in the future, please <a href='https://example.com/unsubscribe.php?id=x'>unsubscribe</a>.";
			$template = array('body' => '<div>{UNSUBSCRIBE_MESSAGE}</div>');

			foreach(array(
				'ann@example.com'                       => 'ann@example.com',
				"o'neill@example.com"                   => "o'neill@example.com",
				'o&#039;neill@example.com'              => "o'neill@example.com",
				'"<em>ann</em>"@example.com'            => '"&lt;em&gt;ann&lt;/em&gt;"@example.com',
				'"<em>ann</em>'.$rest.'"@example.com'   => '"&lt;em&gt;ann&lt;/em&gt;'.str_replace(array('<', '>'), array('&lt;', '&gt;'), $rest).'"@example.com',
			) as $address => $shown)
			{
				$this->eml->arraySet($this->mailOf($template, array('shortcodes' => array('UNSUBSCRIBE_MESSAGE' => 'This message was sent to '.$address.$rest))));

				$this::assertStringContainsString('<div>This message was sent to '.$shown.$rest.'</div>', $this->eml->Body);
			}

			$own = "<p><b>Bye</b>, <a class='btn' href='https://example.com/'>stop</a></p>";
			$this->eml->arraySet($this->mailOf($template, array('shortcodes' => array('UNSUBSCRIBE_MESSAGE' => $own))));
			$this::assertStringContainsString('<div>'.$own.'</div>', $this->eml->Body);
		}

		/**
		 * @param string $placeholder
		 * @param string $value
		 * @param bool $html
		 * @return void
		 */
		private function mailWith($placeholder, $value, $html = true)
		{
			$template = array('subject' => 'To {'.$placeholder.'}', 'body' => '<p title="{'.$placeholder.'}">{'.$placeholder.'}</p>');

			$this->eml->arraySet($this->mailOf($template, array('html' => $html, 'shortcodes' => array($placeholder => $value))));
		}

		/**
		 * @param array $template
		 * @param array $mail
		 * @return array
		 */
		private function mailOf(array $template, array $mail)
		{
			$title = isset($template['title']) ? $template['title'] : 'x';
			unset($template['title']);

			return $mail + array(
				'subject'      => 'x',
				'sender_email' => 'noreply@example.com',
				'sender_name'  => 'Test Person',
				'html'         => true,
				'template'     => $template + array('subject' => 'To {SUBJECT}', 'header' => '<html lang="en"><head><title>'.$title.'</title></head><body>', 'body' => '<div>{BODY}</div>', 'footer' => '</body></html>'),
				'body'         => 'x',
			);
		}

		/**
		 * Test using an email template from e107_plugins/_blank/templates/_blank_template.php
		 * @return void
		 */
		public function testArraySetPluginTemplate()
		{
			$eml = array(
					'subject' 		=> "[PLUGIN TEMPLATE EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "",
					'html'			=> true,
					'priority'      => 1,
					'template'		=> ['plugin'=>'_blank', 'name'=>'_blank', 'key'=>'email'],
					'body'			=> "This is the body text",
					'cc'            => '',
					'shortcodes'    => [
						'NAME'  => "TestName",
						'DATE'  => 'Jan 1st, 2020'
					],
				);

			$this->eml->arraySet($eml);

			$this::assertStringContainsString("noreply@test.com", $this->eml->From);
			$this::assertStringContainsString("Test Person", $this->eml->FromName);
			$this::assertStringContainsString("[PLUGIN TEMPLATE EXAMPLE]", $this->eml->Subject);

			$this::assertStringContainsString('<html lang="en"><body>', $this->eml->Body);

			$this::assertStringContainsString('<div><span>TestName</span> <small>Jan 1st, 2020</small></div><div>This is the body text</div>', $this->eml->Body);
			$this::assertStringNotContainsString('{MEDIA1}', $this->eml->Body);
		}

		public function testArraySetNotifyTemplate()
		{
			$eml = array(
					'subject' 		=> "[URGENT EXAMPLE]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "",
					'html'			=> true,
					'priority'      => 1,
					'template'		=> 'notify',
					'body'			=> "This is the body text",
					'cc'            => ''
				);

			$this->eml->arraySet($eml);

			$this::assertStringContainsString("noreply@test.com", $this->eml->From);
			$this::assertStringContainsString("Test Person", $this->eml->FromName);
			$this::assertStringContainsString("e107: [URGENT EXAMPLE] ", $this->eml->Subject);
			$this::assertStringContainsString("This is the body text", $this->eml->Body);
			$this::assertStringContainsString("<div class='unsubscribe'></div>", $this->eml->Body);
			$this::assertStringNotContainsString('{MEDIA1}', $this->eml->Body);
		}
		public function testMsgHTML()
		{
			$html = "\n
Hi <b>Joe</b><br />

Check out <a href='https://e107.org'>https://e107.org</a><br />
<br />
Thanks,<br />
Admin<br />
<br />
<table>
<tr>
<td>Website:</td><td>https://e107.org</td>
</tr>
<tr>
<td>Github:</td><td>https://github.com/e107inc/</td></tr>
</table>";


			$this->eml->MsgHTML($html);

			$result = json_encode($this->eml->AltBody);
			$expected = str_replace('\r\n', trim(json_encode(e107Email::getLE()), '"'), '"Hi Joe\r\nCheck out https:\/\/e107.org\r\n\r\nThanks,\r\nAdmin\r\n\r\nWebsite:\thttps:\/\/e107.org\t\r\nGithub:\thttps:\/\/github.com\/e107inc\/"');
			$this::assertSame($expected, $result);

		}

		public function testMsgHTMLEmbedsNoFileThatTextNames()
		{
			$this->eml->MsgHTML("<p>Hello</p><p>See src=&quot;{e_IMAGE}logo.png&quot; or background=&quot;{e_THEME}bootstrap5/theme.php&quot;</p>");

			$this::assertSame(array(), $this->eml->getAttachments());
			$this::assertStringContainsString('See src="{e_IMAGE}logo.png" or background="{e_THEME}bootstrap5/theme.php"', $this->eml->Body);
		}

		public function testMsgHTMLEmbedsOnlyImagesFromTheSitesImageFolders()
		{
			$png = file_get_contents(e_IMAGE.'logo.png');
			$image = $this->writeScratchFile($this->makeScratchDir('mail').'outside.png', $png);
			$mediaTemp = e_MEDIA.'temp/';
			$madeMediaTemp = !is_dir($mediaTemp) && mkdir($mediaTemp, 0755, true);
			$button = $mediaTemp.'e107tests_mail_button.png';
			file_put_contents($button, $png);

			try
			{
				$this->eml->MsgHTML("<p><img src='".$image."' alt='' /><img src='{e_THEME}bootstrap5/theme.php' alt='' /><img src='{e_IMAGE}logo.png' alt='' /><img src='{e_MEDIA}temp/e107tests_mail_button.png' alt='' /></p>");
			}
			finally
			{
				self::removeFiles(array($button, e_TEMP.'800x800_logo.png', e_TEMP.'800x800_e107tests_mail_button.png'));

				if($madeMediaTemp)
				{
					rmdir($mediaTemp);
				}
			}

			$attachments = $this->eml->getAttachments();

			$this::assertCount(2, $attachments);
			$this::assertStringEndsWith('_logo.png', $attachments[0][2]);
			$this::assertStringEndsWith('_e107tests_mail_button.png', $attachments[1][2]);
			$this::assertStringContainsString("<img src='".$image."' alt='' /><img src='".e107::getParser()->replaceConstants('{e_THEME}bootstrap5/theme.php', 'full')."' alt='' /><img src='cid:".$attachments[0][7]."' alt='' /><img src='cid:".$attachments[1][7]."' alt='' />", $this->eml->Body);
		}

		public function testMsgHTMLResizesAnImageOnlyToTheWidthItsAddressAsks()
		{
			try
			{
				$this->eml->MsgHTML("<p><img src='{e_IMAGE}logo.png?w=100&amp;prefix=e107tests_mail' alt='' /></p>");
				$attachments = $this->eml->getAttachments();

				$this::assertCount(1, $attachments);
				$this::assertSame('100x800_logo.png', $attachments[0][2]);
				$this::assertFalse(is_file(e_TEMP.'e107tests_mail_logo.png'));
			}
			finally
			{
				self::removeFiles(array(e_TEMP.'100x800_logo.png', e_TEMP.'e107tests_mail_logo.png'));
			}
		}

		public function testMsgHTMLEmbedsNothingForAnAddressHoldingANulByte()
		{
			$this->eml->MsgHTML("<p><img src='{e_IMAGE}logo.png\0.png' alt='' /></p>");

			$this::assertSame(array(), $this->eml->getAttachments());
		}

		public function testMsgHTMLKeepsTheAddressOfAnImageTheMailerCannotRead()
		{
			$resized = e_TEMP.'800x800_logo.png';
			self::removeFiles(array($resized));
			mkdir($resized);

			try
			{
				$this->eml->MsgHTML("<p><img src='{e_IMAGE}logo.png' alt='' /></p>");

				$this::assertSame(array(), $this->eml->getAttachments());
				$this::assertStringContainsString("<img src='".e107::getParser()->replaceConstants('{e_IMAGE}logo.png', 'full')."' alt='' />", $this->eml->Body);
			}
			finally
			{
				rmdir($resized);
			}
		}

		function testSentMimeMessage()
		{
			$eml = array(
					'subject' 		=> "[PREVIEW]",
					'sender_email'	=> "noreply@test.com",
					'sender_name'	=> "Test Person",
					'replyto'		=> "someone@else.com",
					'html'			=> true,
					'priority'      => 1,
			//		'template'		=> 'default',
					'body'			=> "Hi,<br />This is the <b>body</b> text",
					'cc'            => '',
					'shortcodes'    => [
						'NAME'  => "TestName",
						'DATE'  => 'Jan 1st, 2020'
					],
				);

			$this->eml->arraySet($eml);
			$this->eml->AddAddressList('to','recipient@example.com',"Example Recipient");
			$this->eml->preSend();

			$result = $this->eml->getSentMIMEMessage();

			$this::assertStringContainsString('Content-Type: text/plain;', $result);
			$this::assertStringContainsString('This is the body text', $result);

			$this::assertStringContainsString('Content-Type: text/html;', $result);
			$this::assertStringContainsString('Hi,<br />This is the <b>body</b> text', $result);

		}

		/**
		 * @see https://github.com/e107inc/e107/issues/5131
		 * @throws Exception if the {@link e107Email} object cannot be created.
		 */
		function testLogFileHandle()
		{
			$logFilePath = e_ROOT . MAIL_LOG_PATH . 'mailoutlog.log';

			$randomString1 = uniqid();
			$randomString2 = uniqid();

			$this::assertFalse($this->fileContainsString($logFilePath, $randomString1));
			$this::assertFalse($this->fileContainsString($logFilePath, $randomString2));

			$eml = $this->make('e107Email', ['send' => function() { return true; }]);
			$eml->logEnable(2);
			$eml->sendEmail(
				'nobody@example.com',
				"$randomString1 Example",
				['body' => 'Message body']
			);
			$this::assertTrue($this->fileContainsString($logFilePath, $randomString1));
			$eml->sendEmail(
				'nobody2@example.com',
				"$randomString2 Example",
				['body' => 'Message body']
			);
			$this::assertTrue($this->fileContainsString($logFilePath, $randomString2));
		}

		public function testAPriorityGivenAsTextIsSent()
		{
			self::assertStringContainsString("\r\nX-Priority: 1\r\n", $this->messageOf(array('body' => '<p>b</p>', 'priority' => '1')));

			foreach(array('5', 5.0, 5) as $priority)
			{
				$this->eml->Priority = $priority;

				self::assertStringContainsString("\r\nX-Priority: 5\r\n", $this->messageOf(array('body' => '<p>b</p>')));
			}
		}

		public function testAnAddressThatIsNotTakenLeavesTheCheckOfTheNextOnesAsItWas()
		{
			self::assertFalse($this->eml->addAddress("j\xC3\xB6rg@test.com"));
			self::assertFalse($this->eml->addAddress('a..b@test.com'));
			self::assertFalse($this->eml->addAddress('member@intranet'));
			self::assertTrue($this->eml->addAddress('member@test.com'));
		}

		public function testAMailAsTextIsAnnouncedAsTextAfterOneWithHtml()
		{
			self::assertStringContainsString("\r\nContent-Type: multipart/alternative;", $this->messageOf(array('body' => '<p>b</p>')));

			$message = $this->messageOf(array('body' => 'b<br />c', 'html' => false));

			self::assertStringContainsString("\r\nContent-Type: text/plain; charset=utf-8\r\n", $message);
			self::assertStringEndsWith("b\r\nc", trim($message));

			$this->eml->ContentType = 'text/calendar';

			self::assertStringContainsString("\r\nContent-Type: text/calendar; charset=utf-8\r\n", $this->messageOf(array('body' => 'b', 'html' => false)));
		}

		/**
		 * @param array $eml what the mail says beside its sender and subject
		 * @return string the whole message
		 */
		private function messageOf(array $eml)
		{
			$this->eml->clearAllRecipients();
			$this->eml->arraySet($eml + array('subject' => 'Subject', 'sender_email' => 'noreply@test.com', 'sender_name' => 'Test Person', 'html' => true));
			$this->eml->addAddress('member@test.com');

			self::assertTrue($this->eml->preSend());

			return $this->eml->getSentMIMEMessage();
		}

		/**
		 * @dataProvider partsThatAreNotText
		 */
		public function testTheTextOfAMailLeavesOutPartsThatAreNotText($html, $text)
		{
			$this->eml->MsgHTML($html);

			self::assertSame($text, str_replace("\r\n", "\n", $this->eml->AltBody));
		}

		public function partsThatAreNotText()
		{
			return array(
				'a style sheet in front'       => array('<style>p{color:red}</style><p>b</p>', 'b'),
				'a style sheet in between'     => array('<p>b</p><STYLE type="text/css">p{color:red}</STYLE><p>c</p>', 'bc'),
				'two style sheets'             => array('<style>p{}</style><p>b</p><style>i{}</style><p>c</p>', 'bc'),
				'a style sheet in the body'    => array('<html><head></head><body><style>p{}</style><p>b</p></body></html>', 'b'),
				'a script'                     => array('<p>b</p><script>var a = 1;</script><p>c</p>', 'bc'),
				'a title in capitals'          => array('<TITLE>a</TITLE><p>b</p>', 'b'),
				'a head without a body'        => array('<html><head><title>a</title><style>p{}</style></head><p>b</p></html>', 'b'),
				'an end of a head on its own'  => array('<p>b</p></head><p>c</p>', 'bc'),
				'a line behind a whole page'   => array('<html><body><p>b</p></body></html><br />c', "b\nc"),
				'words around a header'        => array('<header>a</header><p>b</p>', 'ab'),
			);
		}

		public function testAFunctionThatTurnsHtmlIntoTextGetsTheWholeHtml()
		{
			self::assertSame('<STYLE>P{}</STYLE>B', $this->eml->html2text('<style>p{}</style>b', 'strtoupper'));
		}

		public function testAnAnswerSentBeforeTheEncryptionIsNotReadAfterIt()
		{
			self::assertTrue($this->connectionThatHolds("250 ok\r\n")->noop());

			$smtp = $this->connectionThatHolds("220 ready\r\n250 ok\r\n");

			self::assertFalse($smtp->startTLS());
			self::assertFalse($smtp->noop());
		}

		/**
		 * @param string $answers what the server has sent already
		 * @return \PHPMailer\PHPMailer\SMTP
		 */
		private function connectionThatHolds($answers)
		{
			list($client, $this->server[]) = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
			fwrite(end($this->server), $answers);

			$smtp = new \PHPMailer\PHPMailer\SMTP();
			$connection = new \e107\Reflection\ReflectionProperty($smtp, 'smtp_conn');
			$connection->setValue($smtp, $client);

			return $smtp;
		}

		/**
		 * @param $filePath
		 * @param $string
		 * @return bool
		 */
		private function fileContainsString($filePath, $string)
		{
			if (!file_exists($filePath)) return false;
			$handle = fopen($filePath, 'r');
			while (($buffer = fgets($handle)) !== false) {
				if (strpos($buffer, $string) !== false) {
					return true;
				}
			}
			return false;
		}
	}
