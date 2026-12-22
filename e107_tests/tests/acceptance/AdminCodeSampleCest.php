<?php

/**
 * A sample its writer typed in a code block stays as typed when an administrator saves the form that holds it, with nothing changed or with a change beside it.
 */
class AdminCodeSampleCest
{
	/** As toDB() stores the sample. */
	const STORED = 'Say [code]&lt;b id=m3v8s&gt;x&lt;/b&gt;, 5 &lt; 6[/code] here';

	/** As the box holds it. */
	const BOX = 'Say [code]<b id=m3v8s>x</b>, 5 < 6[/code] here';

	/** @var string|null the plugin a test installed */
	private $plugin;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();

		if($this->plugin !== null)
		{
			$I->dropPluginInstall($this->plugin);
			$this->plugin = null;
		}

		$I->dropPluginProbe();
	}

	public function aNewsItemKeepsItsSamples(AcceptanceTester $I)
	{
		$this->samplesStay($I, 'news', 'news_id', array('news_body', 'news_extended'), \Test\Rows::news(array(
			'news_title' => 'Sample m3v8s', 'news_sef' => 'sample-m3v8s', 'news_datestamp' => time() - 3600, 'news_author' => 1, 'news_category' => 1,
		)), '/e107_admin/newspost.php?mode=main&action=edit&id=');
	}

	public function aPageAndItsMenuKeepTheirSamples(AcceptanceTester $I)
	{
		$this->samplesStay($I, 'page', 'page_id', array('page_text', 'menu_text'), \Test\Rows::page(array(
			'page_title' => 'Sample m3v8s', 'page_sef' => 'sample-m3v8s', 'page_author' => 1, 'page_datestamp' => time(), 'page_template' => 'default', 'menu_name' => 'sample-m3v8s',
		)), '/e107_admin/cpage.php?mode=overview&action=edit&id=');
	}

	public function aMenuKeepsItsSample(AcceptanceTester $I)
	{
		$this->samplesStay($I, 'page', 'page_id', array('menu_text'), \Test\Rows::page(array(
			'page_title' => '', 'page_sef' => '', 'page_author' => 1, 'page_datestamp' => time(), 'page_template' => 'default', 'menu_name' => 'sample-m3v8s',
		)), '/e107_admin/cpage.php?mode=menu&action=edit&id=');
	}

	public function aCommentKeepsItsSample(AcceptanceTester $I)
	{
		$this->samplesStay($I, 'comments', 'comment_id', array('comment_comment'), \Test\Rows::comment(array(
			'comment_item_id' => 1, 'comment_subject' => 'Re: news', 'comment_author_id' => 1, 'comment_author_name' => 'admin',
			'comment_author_email' => 'admin@example.com', 'comment_datestamp' => time() - 60, 'comment_ip' => '127.0.0.1',
		)), '/e107_admin/comment.php?mode=main&action=edit&id=');
	}

	public function aWelcomeMessageKeepsItsSample(AcceptanceTester $I)
	{
		$this->samplesStay($I, 'generic', 'gen_id', array('gen_chardata'), array(
			'gen_type' => 'wmessage', 'gen_datestamp' => time(), 'gen_user_id' => 1, 'gen_ip' => 'Sample m3v8s', 'gen_intdata' => 255,
		), '/e107_admin/wmessage.php?mode=main&action=edit&id=');
	}

	public function anAnsweredQuestionKeepsItsSample(AcceptanceTester $I)
	{
		$this->havePlugin($I, 'faqs');
		$this->samplesStay($I, 'faqs', 'faq_id', array('faq_answer'), array(
			'faq_parent' => 1, 'faq_question' => 'Sample m3v8s', 'faq_comment' => 0, 'faq_datestamp' => time(), 'faq_author' => 1,
			'faq_author_ip' => '', 'faq_tags' => '', 'faq_order' => 0,
		), '/e107_plugins/faqs/admin_config.php?mode=main&action=edit&id=');
	}

	public function aFeatureKeepsItsSample(AcceptanceTester $I)
	{
		$this->havePlugin($I, 'featurebox');
		$this->samplesStay($I, 'featurebox', 'fb_id', array('fb_text'), array(
			'fb_title' => 'Sample m3v8s', 'fb_mode' => 0, 'fb_class' => 255, 'fb_rendertype' => 0, 'fb_template' => 'default', 'fb_order' => 1,
			'fb_image' => '', 'fb_imageurl' => '', 'fb_category' => 1,
		), '/e107_plugins/featurebox/admin_config.php?mode=main&action=edit&id=');
	}

	public function aDownloadKeepsItsSample(AcceptanceTester $I)
	{
		$this->havePlugin($I, 'download');
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name' => 'Sample m3v8s', 'download_category_sef' => 'sample-m3v8s',
		)));
		$this->samplesStay($I, 'download', 'download_id', array('download_description'), \Test\Rows::download(array(
			'download_name' => 'Sample m3v8s', 'download_sef' => 'sample-m3v8s', 'download_category' => $category,
		)), '/e107_plugins/download/admin_download.php?mode=main&action=edit&id=', '#myform', 'submit_download');
	}

	public function anAcceptedUploadKeepsItsSample(AcceptanceTester $I)
	{
		$this->havePlugin($I, 'download');
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name' => 'Sample m3v8s', 'download_category_sef' => 'sample-m3v8s',
		)));
		$file = uniqid('upload').'.txt';
		$I->writeAppFile('e107_system/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/temp/'.$file, 'fixture');
		$upload = $I->haveInDatabase('e107_upload', array(
			'upload_name' => 'Sample m3v8s', 'upload_file' => $file, 'upload_description' => self::STORED, 'upload_category' => $category, 'upload_owner' => 'download', 'upload_datestamp' => time(),
		));
		$I->haveSitePrefUntilAfter('wysiwyg', '0');

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/upload.php?mode=main&action=edit&id='.$upload);
		$I->submitForm('form[id$=-form]', array('upload_active' => 1, 'upload_category' => 'download__'.$category), 'etrigger_submit');

		$I->seeInDatabase('e107_download', array('download_category' => $category, 'download_description' => self::STORED));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string           $table   without its prefix
	 * @param string           $key     its primary key
	 * @param string[]         $columns those that hold a sample
	 * @param array            $row     the other columns
	 * @param string           $page    the edit form's address, up to the key
	 * @param string           $form
	 * @param string           $button
	 */
	private function samplesStay(AcceptanceTester $I, $table, $key, array $columns, array $row, $page, $form = 'form[id$=-form]', $button = 'etrigger_submit')
	{
		$stored = array_fill_keys($columns, self::STORED);
		$id = $I->haveInDatabase('e107_'.$table, $stored + $row);
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$I->loginAsAdmin();

		foreach(array('', ' and there') as $more)
		{
			$posted = array();

			foreach($columns as $column)
			{
				$posted[$column] = self::BOX.$more;
				$stored[$column] = self::STORED.$more;
			}

			$I->amOnPage($page.$id);

			foreach($columns as $column)
			{
				$I->seeInField($column, self::BOX);
			}

			$I->submitForm($form, $more === '' ? array() : $posted, $button);
			$I->seeInDatabase('e107_'.$table, array($key => $id) + $stored);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string           $plugin installed until the test ends
	 */
	private function havePlugin(AcceptanceTester $I, $plugin)
	{
		$I->havePluginInstalled($plugin);
		$this->plugin = $plugin;
	}
}
