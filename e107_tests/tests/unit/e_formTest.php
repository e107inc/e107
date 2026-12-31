<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2018 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Reflection\ReflectionMethod;

class e_formTest extends \Test\Unit
{
	use \Test\HtmlAttributes;
	use \Test\MemberRows;
	use \Test\PageRows;
	use \Test\PictureReferrerPolicy;
	use \Test\ScriptAccess;
	use \Test\TextareaContent;

	/** @var e_form */
	protected $_frm;

	/** @var array */
	private $foundParserState;

	protected $_id = 567; // simulated record number.


	// admin_ui $fields format..
	/**
	 * Any set to inline=false are not designed to have inline support at all.
	 * @var array
	 */
	protected $_fields = array(

		'text_001' => array('title'=> "Text 001",	'type' => 'text', 'writeParms'=>array('size'=>'xlarge')),

		// 'text_002' etc..  add other configurations with type='text' in here.

		'number_001'    => array('title'=> "Number 001",	'type' => 'number', 'writeParms'=>array('min'=>0)),
		//	'number_002'    => array('title'=> "Number 002",	'type' => 'number', 'inline'=>true, 'writeParms'=>array('min'=>0)),

		'bool_001'      => array('title'=> "Bool 001",	'type' => 'bool', 'writeParms'=>array('size'=>'xlarge')),
	//	'bool_002'      => array('title'=> "Bool 002",	'type' => 'bool', 'inline'=>true, 'readParms' => array ('enabled'=>'TÉMA', 'disabled'=>'ČLÁNOK'), 'writeParms' => array ('enabled'=>'TÉMA', 'disabled'=>'ČLÁNOK'), ),

		'dropdown_001'  => array('title'=>'Dropdown 001', 'type'=>'dropdown', 'tab'=>1, 'writeParms' => array('optArray'=>array('opt_value_1'=>'Label 1', 'opt_value_2'=>'Label 2')) ),
		'dropdown_002' => array(
			'title'      => 'Dropdown 002',
			'type'       => 'dropdown',
			'width'      => 'auto',
			'readonly'   => false,
			'filter'     => true,
			'thclass'    => 'center',
			'class'      => 'center',
			'writeParms' => array(
				'empty' => 0,
				'optArray' => array(
					0 => "Option 0",
					1 => "Option 1",
					2 => "Option 2"
				),
			),
			'readParms'  => array(
				'optArray' => array(
					0 => "Option 0",
					1 => "Option 1",
					2 => "Option 2"
				),
			),
			'tab'        => 0,
		),


		'textarea_001'      => array('title'=> "Textarea 001",	'type' => 'textarea', 'writeParms'=>array('size'=>'xlarge','rows'=> 5)),

		'layout_001'        => array ( 'title' => 'Layouts 001', 'type' => 'layouts',  'writeParms' => 'plugin=news&id=news_view&merge=1' ), // 'news', 'news_view', 'front'
		'layout_002'        => array ( 'title' => 'Layouts 002', 'type' => 'layouts', 'writeParms'=>array('plugin'=>'news', 'id'=>'news_view', 'area'=> 'front', 'merge'=>false)), // 'news', 'news_view', 'front'

		'image_001' 	    => array('title'=>"Image 001",	'type' => 'image', 	'inline'=>false, 'data' => 'str', 'width' => '100px',	'thclass' => 'center', 'class'=>'center', 'readParms'=>'thumb=60&thumb_urlraw=0&thumb_aw=60&legacyPath={e_FILE}downloadimages', 'readonly'=>TRUE,	'batch' => FALSE, 'filter'=>FALSE),
		'image_002' 	    => array('title'=>"Image 002",	'type' => 'image', 	'inline'=>false, 'data' => 'str', 'width' => '100px',	'thclass' => 'center', 'class'=>'center', 'readParms'=>'thumb=60&thumb_urlraw=0&thumb_aw=60&legacyPath={e_FILE}downloadimages', 'readonly'=>TRUE,	'batch' => FALSE, 'filter'=>FALSE),

		'checkboxes_001'       => array('title'=>'Checkboxes', 'type'=>'checkboxes', 'writeParms'=>array('optArray'=>array(1=>'Check Opt 1', 2=>'Check Opt 2', 3=>'Check Opt 3', 4=>'<img src="images/foo.jpg" />'))),
		'country_001'       => array('title'=>'Country',    'type'=>'country'),
		'country_002'       => array('title'=>'Country',    'type'=>'country'),
		'ip_001'            => array('title'=>'IP',         'type'=>'ip',           'inline'=>false),
		'templates_001'     => array('title'=>'Templates',  'type'=>'templates', 'writeParms'=>array('plugin'=>'forum')),
		'radio_001'         => array('title'=>'Radio',      'type'=>'radio', 'writeParms'=>array('optArray'=>array(1=>'Radio Opt 1', 2=>'Radio Opt 2', 3=>'Radio Opt 3'))),
		'tags_001'          => array('title'=>'Tags',       'type'=>'tags'),
		'bbarea_001'        => array('title'=>'BBarea',     'type'=>'bbarea',       'inline'=>false),
		'icon_001'          => array('title'=>'Icon',       'type'=>'icon',         'inline'=>false),
		//	'media_001'         => array('title'=>'Media',      'type'=>'media',        'inline'=>false),
		'file_001'          => array('title'=>'File',       'type'=>'file',         'inline'=>false),
		'files_001'         => array('title'=>'Files',       'type'=>'files',    'data'=> 'json', 'inline'=>false),
		'datestamp_001'     => array('title'=>'Datestamp',  'type'=>'datestamp',    'inline'=>false),
		'date_001'          => array('title'=>'Date',       'type'=>'date'),
		'userclass_001'     => array('title'=>'Userclass',   'type'=>'userclass'),
		'userclasses_001'   => array('title'=>'Userclasses', 'type'=>'userclasses'),
		'user_001'          => array('title'=>'User',       'type'=>'user'),
		'url_001'           => array('title'=>'URL',        'type'=>'url',          'inline'=>false),
		'email_001'         => array('title'=>'Email',      'type'=>'email',        'inline'=>false),
		'hidden_001'        => array('title'=>'Hidden',     'type'=>'hidden',       'inline'=>false),
		//	'method_001'        => array('title'=>'Method' ,    'type'=>'method',       'inline'=>false),
		'language_001'      => array('title'=>'Language' ,  'type'=>'language'),
		'userclass_002'     => array('title'=>'Userclass',   'type'=>'userclass', 'writeParms'=>array('default'=>255 /* e_UC_NOBODY*/)),

		'media_001'     => array('title'=>'Media',   'type'=>'media', 'data'=>'json', 'inline'=>false),

		'dropdown_003' => array ( 'title' => 'Location', 'type' => 'dropdown', 'data' => 'safestr', 'tab' => 2, 'inline' => false, 'readParms' => array ( 'type' => 'checkboxes', ), 'width' => 'auto', 'thclass' => 'left', 'class' => 'left', 'nosort' => false, 'batch' => true, 'filter' => true, 'table' => 'news', 'alias' => 'n.news_render_type', 'field' => 'news_render_type', '__tableField' => 'n.news_render_type', '__tableFrom' => '`#news`.news_render_type AS n.news_render_type', 'writeParms' => array ( 'optArray' => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ), 'multiple' => 1, 'empty'=>'0' ), ),
		'dropdown_004'  => array ( 'title' => 'Robots', 'type' => 'dropdown', 'data' => 'safestr', 'tab' => 1, 'inline' => false, 'readParms' => array ( 'type' => 'checkboxes', ), 'writeParms' => array ( 'multiple' => 1, 'optArray' => array ( 'noindex' => 'NoIndex', 'nofollow' => 'NoFollow', 'noarchive' => 'NoArchive', 'noimageindex' => 'NoImageIndex', ), 'title' => array ( 'noindex' => 'Prevent search engines from indexing this item.', 'nofollow' => 'Prevent search engines from following links in this item.', 'noarchive' => 'Prevent cached copies of this item from appearing in search results.', 'noimageindex' => 'Prevent search engines from indexing images of this item.', ), ), 'width' => 'auto', 'thclass' => 'left', 'class' => 'left', 'nosort' => false, 'batch' => true, 'filter' => true, 'table' => 'news', 'alias' => 'n.news_meta_robots', 'field' => 'news_meta_robots', '__tableField' => 'n.news_meta_robots', '__tableFrom' => '`#news`.news_meta_robots AS n.news_meta_robots', ) ,


		//	'lanlist_001'       => array('title'=>'Lanlist' ,   'type'=>'lanlist',      'inline'=>false),

	);

	// simulated database/form values.
	protected $_values = array(
		'text_001'          => 'some text',

		'number_001'        => 555,
		'number_002'        => 444,

		'bool_001'          => 1,
		'bool_002'          => 1,

		'dropdown_001'      => 'opt_value_2',
		'dropdown_002'      => '2',
		'dropdown_003'      => '',
		'dropdown_004'      => '',

		'textarea_001'      => "the quick brown fox jumps over the lazy dog",

		'layout_001'        => 'default',
		'layout_002'        => 'default',

		'image_001'         => '{e_THEME}bootstrap3/images/e107_adminlogo.png',
		'image_002'         => 'butterfly.jpg',

		'checkboxes_001'       => '2,3',
		'country_001'       => 'au',
		'country_002'       => '',
		'ip_001'            => '::1',
		'templates_001'     => 'mytemplate',
		'radio_001'         => 2,
		'tags_001'          => 'keyword1,keyword2,keyword3',
		'bbarea_001'        => '[html]<b>bold</b>[/html]',
		'icon_001'          => '{e_IMAGE}e107_icon_32.png',

		'file_001'          => '{e_MEDIA_FILE}test.zip',
		'files_001'         => '[
    {
        "path": "{e_MEDIA_FILE}test.zip",
        "name": "test.zip",
        "id": "171"
    },
    {
        "path": "",
        "name": "",
        "id": ""
    },
    {
        "path": "",
        "name": "",
        "id": ""
    },
    {
        "path": "",
        "name": "",
        "id": ""
    },
    {
        "path": "",
        "name": "",
        "id": ""
    }
]',
		'datestamp_001'     => 1699048024,
		'date_001'          => '2018-08-23',
		'userclass_001'     => 0,
		'userclasses_001'   => '0,1',
		'user_001'          => 1,
		'url_001'           => 'https://e107.org',
		'email_001'         => 'me@email.com',
		'hidden_001'        => 'hidden-value',
		'method_001'        => 'custom-value',
		'language_001'      => 'fr',
		'userclass_002'     => '',
		'media_001'         => '[
    {
        "path": "{e_MEDIA_IMAGE}2020-12\/logo_alone_1050.jpg"
    },
    {
        "path": "{e_MEDIA_IMAGE}2020-12\/no1.png"
    },
]'
		//		'lanlist_001'       => 'German',
	);

	protected function _before()
	{
		$this->foundParserState = $this->parserState();

		e107::loadAdminIcons();

		try
		{
			$this->_frm = e107::getForm();
		//	$this->_frm->__construct();
		}
		catch (Exception $e)
		{
			self::fail("Couldn't load e_form object");
		}


		e107::getParser()->setFontAwesome(5);

		e107::includeLan(e_PLUGIN.'forum/languages/English/English_front.php');

		include_once(e_PLUGIN.'forum/forum_class.php');
		require_once(e_PLUGIN.'forum/templates/forum_icons_template.php');

		$this->writeAppFile('e107_files/downloadimages/butterfly.jpg',
			file_get_contents(e_PLUGIN.'gallery/images/butterfly.jpg'));
	}

	protected function _after()
	{
		$this->removePages();
		$this->restoreParserState($this->foundParserState);
		$this->dropMemberRows();
	}


	public function testGetCountry()
	{

		$tests = array(
			array('value'=>'', 'expected'=>''),
			array('value'=>'au', 'expected'=>'Australia')
		);

		foreach($tests as $t)
		{
			$actual = $this->_frm->getCountry($t['value']);
			self::assertEquals($t['expected'], $actual);
		}

		// return array.
		$actual = $this->_frm->getCountry();
		self::assertArrayHasKey('au',$actual);

	}


	public function testHelp()
	{
		$result = $this->_frm->help('my tip');
		self::assertSame("<i class='admin-ui-help-tip far fa-question-circle' ><!-- --></i><div class=\"field-help\" data-placement=\"left\" style=\"display:none\">my tip</div>", $result);
	}

	public function testTabs()
	{
		$array = [
				0 => ['caption'=> 'Cap 0', 'text'=>'Text 0'],
				1 => ['caption'=> 'Cap 1', 'text'=>'Text 1'],
		];

		// Test 1
		$opt = ['active'=>'1', 'fade'=>true];
		$result = $this->_frm->tabs($array,$opt);
		self::assertStringContainsString('<a class="nav-link active" href="#tab-1"',$result, 'Test 1 Nav Failed'); // Nav
		self::assertStringContainsString("href=\"#tab-1\" data-toggle='tab' data-bs-toggle='tab'>", $result, 'Test 1 Toggle Failed'); // Toggle
		self::assertStringContainsString('<div class="tab-pane fade in active" id="tab-1"', $result, 'Test 1 Pane Failed'); // Pane

		// Test 2.
		$opt = array();
		$result = $this->_frm->tabs($array,$opt);
		self::assertStringContainsString('<a class="nav-link active" href="#tab-0"',$result, 'Test 2 Nav Failed'); // Nav
		self::assertStringContainsString('<div class="tab-pane active" id="tab-0"', $result, 'Test 2 Pane Failed'); // Pane

		// Test 3.
		$opt = ['active'=>'slide2'];
		$array = [
			'slide1' => ['caption'=> 'Cap 0', 'text'=>'Text 0'],
			'slide2' => ['caption'=> 'Cap 1', 'text'=>'Text 1'],
		];

		$result = $this->_frm->tabs($array,$opt);
		self::assertStringContainsString('<li class="nav-item active"><a class="nav-link active" href="#slide2"',$result, 'Test 3 Nav Failed'); // Nav
		self::assertStringContainsString('<div class="tab-pane active" id="slide2"', $result, 'Test 3 Pane Failed'); // Pane

	}


	public function testCarousel()
	{
		$slides = [
			1 => ['caption'=>'Slide 1', 'text'=>'slide 1'],
			2 => ['caption'=>'Slide 2', 'text' => 'slide 2'],
			3 => ['caption' => 'Slide 3', 'text'=> 'slide 3']
		];

		$parms = ['default'=>12, 'indicators'=>false, 'navigation'=>false, 'wrap'=>true, 'interval'=>false, 'data'=>false];
		$result = $this->_frm->carousel('test-carousel', $slides, $parms);
		$expected = "<div id='test-carousel' class='carousel slide' data-ride='carousel' data-wrap='1' data-interval='0'>";
		self::assertStringContainsString($expected, $result);


		$parms = ['default'=>12, 'indicators'=>false, 'navigation'=>false, 'wrap'=>false, 'interval'=>false, 'data'=>false];
		$result = $this->_frm->carousel('test-carousel', $slides, $parms);
		$expected = "<div id='test-carousel' class='carousel slide' data-ride='carousel' data-wrap='' data-interval='0'>";
		self::assertStringContainsString($expected, $result);

	}

	public function testCarouselForBootstrap5()
	{
		$frm = new e_form();
		$bootstrap = new ReflectionProperty('e_form', '_bootstrap');
		$bootstrap->setAccessible(true);
		$bootstrap->setValue($frm, 5);
		$slides = [['text' => 'slide 1'], ['text' => 'slide 2']];

		$still = "data-bs-ride='false' data-bs-wrap='false' data-bs-interval='0'>";

		$cases = [
			[$still, ['wrap' => false, 'interval' => false]],
			[$still, ['wrap' => false, 'interval' => 'false']],
			["data-bs-ride='carousel' data-bs-wrap='true' data-bs-interval='5000'>", ['wrap' => true, 'interval' => 5000]],
			["data-bs-ride='carousel'>", []],
		];

		foreach($cases as $case)
		{
			self::assertStringContainsString("<div id='test-carousel' class='carousel slide' ".$case[0], $frm->carousel('test-carousel', $slides, $case[1]));
		}
	}

	public function testCopyable()
	{
		$result = $this->_frm->copyable('curl -fsS \'http://x/cron.php?token=a<script>alert(1)</script>\'', ['label'=>'Command']);

		self::assertStringContainsString('<div class="e-copyable">', $result);
		self::assertStringContainsString('<label class="e-copyable-label">Command</label>', $result);
		self::assertStringContainsString('<pre class="e-copyable-text" dir="ltr">', $result);
		self::assertStringContainsString('e-copyable-btn', $result);
		self::assertStringContainsString('data-copied="'.LAN_EFORM_COPIED.'"', $result);
		self::assertStringContainsString('>'.LAN_EFORM_COPY.'</button>', $result);

		self::assertStringNotContainsString('<script>', $result, 'the text must not be able to open a tag');
		self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $result);
		self::assertStringNotContainsString('curl -fsS \'', $result, 'the quotes around the URL must be escaped too');

		$plain = $this->_frm->copyable('* * * * * php -q cron.php');

		self::assertStringNotContainsString('e-copyable-label', $plain, 'no label was asked for');
		self::assertStringContainsString('<pre class="e-copyable-text" dir="ltr">* * * * * php -q cron.php</pre>', $plain);
	}


	public function testText()
	{
		$result = $this->_frm->renderElement('crazy"key', "crazy'value", ['type' => 'text']);
		self::assertEquals(
			"<input type='text' name='crazy&quot;key' value='crazy&#039;value' maxlength='255' "
			. " id='crazy&quot;key' class='tbox form-control' />",
			$result
		);
	}

	public function testTextBadNormalizationSource()
	{
		$result = $this->_frm->renderElement('crazy&quot;key', "crazy&#039;value", ['type' => 'text']);
		self::assertEquals(
			"<input type='text' name='crazy&quot;key' value='crazy&#039;value' maxlength='255' "
			. " id='crazy&quot;key' class='tbox form-control' />",
			$result
		);
	}

	/**
	 * @return array the element type of a link field and a stored address a form would show altered if it decoded it
	 */
	public function linkAddressesAFormCouldDecode()
	{
		return array(
			'a percent-encoded line break in a text box'   => array('text', 'javascript://%0Avoid(0)'),
			'a percent-encoded colon in an address box'    => array('url', 'javascript%3Avoid(0)'),
			'a percent-encoded plus sign'                  => array('url', 'search.php?q=a%2Bb'),
			'a stored quote'                               => array('url', 'javascript:alert(&quot;e107&quot;)'),
			'a stored dollar sign'                         => array('text', 'page.php?x=&#036;1'),
			'an encoded ampersand'                         => array('url', 'news.php?a=1&amp;b=2'),
		);
	}

	/**
	 * @dataProvider linkAddressesAFormCouldDecode
	 * @param string $type
	 * @param string $address
	 */
	public function testALinkAddressFieldShowsTheAddressAsItIsStoredOrPosted($type, $address)
	{
		$model = new e_admin_model();
		$model->setData(array('address' => $address));

		self::assertSame($address, $this->shownLinkAddress($model, $type), 'as stored');

		$model->setPostedData('address', $address.'#posted');

		self::assertSame($address.'#posted', $this->shownLinkAddress($model, $type), 'as posted, when the form comes back from a save it refused');
	}

	/**
	 * @param e_admin_model $model
	 * @param string $type
	 * @return string the value a browser reads from the address box of the model's edit form
	 */
	private function shownLinkAddress($model, $type)
	{
		$fields = array('address' => array('title' => 'Address', 'type' => $type, 'data' => 'str', 'linkAddress' => true));
		$form = $this->_frm->renderCreateFieldset('link-address', array('fields' => $fields), $model);

		self::assertSame(1, preg_match("/<input type='text' name='address' value='([^']*)'/", $form, $match), "the form has no address box:\n".$form);

		return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	/**
	 * An editor box the rich-text editor reads as HTML is given stored text that is not HTML as the text the page shows.
	 */
	public function testAnEditorBoxGivesTheRichTextEditorTheTextAsStored()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4'), 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);

		try
		{
			$readsAs = array(
				'&lt;details open ontoggle=alert(1)&gt;x&lt;/details&gt;' => '&lt;details open ontoggle=alert(1)&gt;x&lt;/details&gt;',
				'<p><b>Legacy</b> &amp; more</p>'                       => '<p><b>Legacy</b> &amp; more</p>',
				'[html]<p class=&quot;lead&quot;>Q&amp;A</p>[/html]'     => '[html]<p class="lead">Q&amp;A</p>[/html]',
				'[html]<p><a href=&quot;/a?b=%22c%22&quot;>%3Cb%3E</a></p>[/html]' => '[html]<p><a href="/a?b=%22c%22">%3Cb%3E</a></p>[/html]',
				'Intro [html]<p title=&quot;a data-x=1 b&quot;>&lt;b&gt;</p>[/html]' => 'Intro [html]<p title="a data-x=1 b">&lt;b&gt;</p>[/html]',
			);

			foreach($readsAs as $stored => $expected)
			{
				e107::wysiwyg(false);
				self::assertSame($expected, $this->editorBoxText(array('body' => $stored)), $stored);
				e107::wysiwyg(false);
				self::assertSame($expected, html_entity_decode($this->_frm->richTextValue($stored), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'as a page outside the admin UI gives it: '.$stored);
			}

			$languages = e107::serialize(array(e_LANGUAGE => '&lt;b&gt;x&lt;/b&gt;'), 'json');
			self::assertSame('&lt;b&gt;x&lt;/b&gt;', $this->editorBoxText(array('body' => $languages), array('multilan' => true, 'data' => 'json'), 'body['.e_LANGUAGE.']'), 'a box with a text per language');

			foreach(array('&lt;b&gt;x&lt;/b&gt;', '<p><b>Legacy</b></p>') as $stored)
			{
				self::assertSame($stored, $this->editorBoxText(array('body' => array(e_LANGUAGE => $stored)), array('multilan' => true), 'body['.e_LANGUAGE.']'), 'a text per language, held as text: '.$stored);
			}
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * @return array[] a text as it is written, and whether it holds something the rich-text editor leaves out
	 */
	public function textsForAnEditorBox()
	{
		return array(
			'text'                => array('<h2>Title</h2><p class="lead" title="a &quot;b&quot;">one <a href="/a?b=1&amp;c=2">two</a> &lt;script&gt;a();&lt;/script&gt; C:\\d</p>', false),
			'embeds'              => array('<iframe src="https://example.com/map" width="600" height="450"></iframe><form action="/a" method="post"><input type="text" name="a"><button type="submit">Go</button></form>', false),
			'a comment'           => array('<p>one</p><!-- <script>a();</script> --><p>two</p>', false),
			'an email address'    => array("<p><a href=\"/contact\" onmouseover='window.status=\"mai\"+\"lto:\"+\"a\"+\"@\"+\"example.com\"; return true;' onmouseout='window.status=\"\";return true;'>a</a></p>", false),
			'a script'            => array('<p>one</p><script>a(1 < 2, "b");</script><p>two</p>', true),
			'an event attribute'  => array('<p><button type="button" class="c" onclick="a(this, \'b\')">one</button></p>', true),
			'a data attribute'    => array('<ul class="nav"><li><a href="#one" data-toggle="tab">one</a></li></ul>', true),
			'code samples'        => array('<pre class="a">if (b) { c(); }'."\n".'{SITENAME}</pre><code>{X}</code><script>a({b: 1});</script><p>{SITENAME}</p>', true),
			'a code block'        => array('<p onclick="a()">[code]<b class="c">{X} &lt; &amp;amp; $c&nbsp;</b>[/code] [b]b[/b] &lt;i&gt; &amp;lt;</p>', true),
			'signs in a script'   => array('<script>a("%20 %3C 100% \\\\n &amp;", `$1 ${b}`);'."\r\n\t".'</script>', true),
			'a code in a status'  => array("<p><a href=\"/a\" onmouseover='window.status=\"mai\"+\"lto:\"+\"[b]\"+\"@\"+\"a\"; return true;'>a</a></p>", true),
			'more than a status'  => array("<p><a href=\"/a\" onmouseover='window.status=\"a\"+b(); return true;'>a</a></p>", true),
		);
	}

	/**
	 * A text with script opens in a box without the rich-text editor, which says so. Saving a box as it stands keeps the text byte for byte, but for the status text that old mail links bring along.
	 *
	 * @dataProvider textsForAnEditorBox
	 * @param string $written
	 * @param bool   $holdsScript
	 */
	public function testAnEditorBoxShowsATextWithScriptAsSource($written, $holdsScript)
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form, $written, $holdsScript)
		{
			$tp = e107::getParser();

			foreach (array('[html]'.$written.'[/html]', $written) as $text)
			{
				$stored = $tp->toDB($text);
				$box = $form->editorBox($form->modelOf(array('body' => $stored)));

				$form->assertSame($holdsScript, strpos($box, 'e-wysiwyg') === false, $box);
				$form->assertSame($holdsScript, strpos($box, "<div class='alert alert-warning'>") !== false, $box);

				$expected = $holdsScript ? $stored : $tp->toDBLeavingOutScript($text);
				$form->assertSame($expected, $tp->toDB($form->editorBoxText(array('body' => $stored))));
			}
		});
	}

	/**
	 * @return array[] a text as somebody without the script class wrote it
	 */
	public function textsWithQuotes()
	{
		return array(
			'attributes'            => array('<p class="lead" title="one two=three four">a "b" \'c\' &amp; <a href="/a?b=1&amp;c=2">d</a></p>'),
			'names in a value'      => array('<p title="a onclick=b() c">d</p>'),
			'names, single quotes'  => array("<p title='a \"b\" onclick=c() d'>e</p>"),
			'a typed quote'         => array('<p title="a&quot; onclick=b() c">d</p>'),
			'a typed number'        => array('<p title="a&#34; onclick=b() \'c\' &#x22; d">e</p>'),
			'a quote typed twice'   => array('<p title="a&amp;quot; onclick=b() c">d &amp;quot; e</p>'),
			'a picture and a style' => array('<p style="font-family: \'A B\'"><img src="/a.png" alt="a &quot;b&quot; c"></p>'),
			'text'                  => array('a "b" \'c\' \\ d'),
			'BBCode'                => array("[b]a \"b\"[/b] [link=/a]c[/link]\nd"),
		);
	}

	/**
	 * A form that is sent before the rich-text editor runs keeps the text, and nobody is told about script that isn't there.
	 *
	 * @dataProvider textsWithQuotes
	 * @param string $written
	 */
	public function testAnEditorBoxSentAsItStandsKeepsTheText($written)
	{
		$form = $this;

		foreach (array(e_UC_PUBLIC, e_UC_NOBODY) as $class)
		{
			$this->whereEverybodyMayPostScript(function () use ($form, $written)
			{
				$tp = e107::getParser();
				$stored = $tp->toDB($written);
				$box = $form->editorBox($form->modelOf(array('body' => $stored)));

				$form->assertStringContainsString('e-wysiwyg', $box);
				$form->assertStringNotContainsString('alert-warning', $box);
				$form->assertSame($stored, $tp->toDB($form->editorBoxText(array('body' => $stored))));
			}, $class);
		}
	}

	/**
	 * Whatever a box holds, the editor shows the page's text and a save keeps it, however often its signs are encoded.
	 */
	public function testTheEditorShowsAndSavesTheTextOfThePage()
	{
		$form = $this;
		$editor = $this->parserOfTheEditor();

		foreach (array(e_UC_PUBLIC, e_UC_NOBODY) as $class)
		{
			$this->whereEverybodyMayPostScript(function () use ($form, $editor, $class)
			{
				$tp = e107::getParser();
				$page = function ($stored) use ($form, $tp)
				{
					return $form->asTheBrowserHasIt($tp->toHTML($stored, true, 'BODY'));
				};

				foreach ($form->textsWithEncodedSigns() as $written)
				{
					$stored = $tp->toDB($written);
					$hasHtml = strpos($stored, '[html]') === 0;
					$expected = $page($class === e_UC_PUBLIC ? $tp->toDBLeavingOutScript($tp->textStoredAs($stored)) : $stored);
					$boxes = array(
						'the form'   => $form->editorBox($form->modelOf(array('body' => $stored))),
						'the plugin' => e107::getForm()->bbarea('body', htmlspecialchars($hasHtml ? $tp->htmlAsWritten($stored) : $stored, ENT_QUOTES)),
					);

					foreach ($boxes as $whose => $box)
					{
						$text = $form->textOfBox($box);

						if (strpos($box, 'e-wysiwyg') === false)
						{
							$form->assertSame($stored, $tp->toDB($form->asABrowserPosts($text)), 'source of '.$stored);
							continue;
						}

						$shown = $form->asTheBrowserHasIt($editor->toHTML($text));
						$saved = $page($tp->toDB($form->asABrowserPosts($editor->toDB($shown))));

						$form->assertSame($expected, $page($tp->toDB($form->asABrowserPosts($text))), $whose.', saved before the editor started: '.$stored);
						$form->assertSame($expected, $shown, $whose.', in the editor: '.$stored);
						$form->assertSame($expected, $saved, $whose.', saved by the editor: '.$stored);
					}
				}
			}, $class);
		}
	}

	/**
	 * @return e107TinyMceParser that somebody who may post HTML gets
	 */
	private function parserOfTheEditor()
	{
		@define('TINYMCE_UNIT_TEST', true);
		require_once(e_PLUGIN.'tinymce4/plugins/e107/parser.php');

		$editor = $this->make('e107TinyMceParser');
		$editor->setHtmlClass(e_UC_PUBLIC);

		return $editor;
	}

	/**
	 * @return string[] texts of the signs that change when they are decoded once too often, the same ones each time
	 */
	public function textsWithEncodedSigns()
	{
		$signs = array('&', '"', "'", '\\', '<', '>', '&amp;', '&quot;', '&#34;', '&#039;', '&#x27;', '&lt;', '&gt;', '&#092;',
			'&amp;quot;', '&amp;#039;', '&amp;lt;', '&amp;amp;', '&amp;amp;quot;', 'a', ' b=c ', "\r\n");
		$beside = array('', '', ' onclick="d()"', ' onmouseover=\'window.status="mai"+"lto:"+"e"+"@"+"f"; return true;\'');
		$draw = function ($most) use ($signs)
		{
			for ($text = '', $i = mt_rand(1, $most); $i > 0; $i--)
			{
				$text .= (mt_rand(0, 2) ? '' : '\\').$signs[mt_rand(0, count($signs) - 1)];
			}

			return $text;
		};

		mt_srand(2316);
		$texts = array();

		for ($i = 0; $i < 150; $i++)
		{
			$quote = mt_rand(0, 1) ? '"' : "'";
			$value = str_replace($quote, '', $draw(6));
			$text = str_replace('<', '< ', $draw(6));
			$html = '<p title='.$quote.$value.$quote.$beside[mt_rand(0, 3)].'>'.$text.'</p>';
			$texts[] = $html;
			$texts[] = '[html]'.$html.'[/html]';
		}

		mt_srand();

		return $texts;
	}

	/**
	 * @param string $html
	 * @return string $html as a browser writes it once it has read it
	 */
	public function asTheBrowserHasIt($html)
	{
		$html = str_replace(array('<!-- bbcode-html-start -->', '<!-- bbcode-html-end -->'), '', $html);
		$page = $this->parsedCell($html);
		$written = '';

		foreach ($page->getElementsByTagName('body')->item(0)->childNodes as $node)
		{
			$written .= $page->saveHTML($node);
		}

		return preg_replace(array('~\s+~u', '~ ?<br> ?~'), array(' ', '<br>'), $written);
	}

	/**
	 * @param string $text
	 * @return string $text as a browser posts it from a box
	 */
	public function asABrowserPosts($text)
	{
		return preg_replace('~\r\n?|\n~', "\r\n", str_replace("\0", "\xEF\xBF\xBD", $text));
	}

	/**
	 * A box is opened by the text that a browser will have in it, whatever line breaks and codes it was given.
	 */
	public function testAnEditorBoxIsOpenedByTheTextThatABrowserHasInIt()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$tp = e107::getParser();
			$frm = e107::getForm();
			$given = array('&LT;p&GT;a&LT;/p&GT;&LT;script&GT;b()&LT;/script&GT;');

			foreach (array("\r", "\r\n", "\n", "\0") as $sign)
			{
				foreach (array('<'.$sign.'pre><script>b()</script><!--', '<p>a</p>'.$sign.'<script>b()</script>') as $stored)
				{
					$box = $form->editorBox($form->modelOf(array('body' => $stored)));

					$form->assertStringNotContainsString('e-wysiwyg', $box, json_encode($stored));
					$form->assertStringContainsString('<script>b()</script>', $form->textOfBox($box));
					$given[] = htmlspecialchars(str_replace('b()', 'c()', $stored), ENT_QUOTES);
				}
			}

			foreach ($given as $value)
			{
				$box = $frm->bbarea('body', $value);
				$saved = $tp->toDB($form->asABrowserPosts($form->textOfBox($box)));

				$form->assertStringContainsString('this will be left out: script.', $box, json_encode($value));
				$form->assertStringNotContainsString('<script', $tp->toHTML($saved, true, 'BODY'), json_encode($value));
			}
		});
	}

	/**
	 * A box that can't open as source holds what can be saved from it, and the page names what is left out.
	 */
	public function testAnEditorBoxThatNobodyJudgedHoldsNoScript()
	{
		$form = $this;
		$text = '<p class="a" onclick="'.uniqid('b').'()">one &lt;b&gt;</p><script>c("d")</script>';

		foreach (array(e_UC_PUBLIC => true, e_UC_NOBODY => false) as $class => $mayPostScript)
		{
			$this->whereEverybodyMayPostScript(function () use ($form, $text, $mayPostScript)
			{
				$frm = e107::getForm();

				foreach (array('[html]'.$text.'[/html]', $text) as $given)
				{
					$box = $frm->bbarea('body', htmlspecialchars($given, ENT_QUOTES));
					$kept = str_replace($text, '<p class="a">one &lt;b&gt;</p>', $given);

					$form->assertStringContainsString('e-wysiwyg', $box);
					$form->assertStringContainsString('>'.htmlspecialchars($mayPostScript ? $kept : $given, ENT_QUOTES).'</textarea>', $box);
					$form->assertSame($mayPostScript, strpos($box, 'this will be left out: onclick, script.') !== false, $box);
				}
			}, $class);
		}
	}

	/**
	 * A stored text that the page shows without script, because it can be read in two ways, isn't taken for one with script of its author's own.
	 */
	public function testATextThatCanBeReadInTwoWaysOpensAsThePageShowsIt()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$tp = e107::getParser();
			$text = '<p>a</p><p><a href=&quot;#&quot; title=&#039;&quot;&{&#039; data-x=1 b=}&#039;>c</a></p>';

			foreach (array($text, '[html]'.$text.'[/html]') as $stored)
			{
				$form->assertTrue($tp->isInDoubt($stored), $stored);

				$box = $form->editorBox($form->modelOf(array('body' => $stored)));
				$saved = $tp->toDB($form->editorBoxText(array('body' => $stored)));

				$form->assertStringContainsString('e-wysiwyg', $box);
				$form->assertStringContainsString('this will be left out: data-x.', $box);
				$form->assertStringNotContainsString('data-x', $saved);
				$form->assertStringContainsString('>c</a></p>', $saved);
				$form->assertFalse($tp->isInDoubt($saved), $saved);
			}
		});
	}

	public function testAnEditorBoxKeepsTheHideBlocksThatAPageLeavesOut()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			foreach (array('<iframe src=&quot;/a&quot;>b <c</iframe>[hide]x9k[/hide]<iframe src=&quot;/d&quot;></iframe>', 'b [hide]x9k <iframe src=&quot;/a&quot;>c[/hide]</iframe>') as $stored)
			{
				$box = $form->editorBox($form->modelOf(array('body' => $stored)));

				$form->assertStringNotContainsString('x9k', e107::getParser()->toHTML($stored, true, 'BODY'));
				$form->assertStringContainsString('x9k', $form->textOfBox($box));
			}
		});
	}

	/**
	 * @return string[] stored texts that can be read in two ways
	 */
	public function textsInDoubt()
	{
		return array(
			'<p>a</p><p><a href=&quot;#&quot; title=&#039;&quot;&{&#039; onclick=b() x=}&#039;>c</a></p>',
			'<p title=&quot;<!-- a &quot; onclick=b() --> c&quot;>d</p>',
			'<p title=&quot;a &{ &amp;quot;b&amp;quot; c&quot; onclick=&quot;d()&quot;>e</p>',
		);
	}

	public function testATextInDoubtOpenedBySomebodyWhoMayPostScriptIsSavedAsThePageShowsIt()
	{
		$form = $this;
		$editor = $this->parserOfTheEditor();
		$this->whereEverybodyMayPostScript(function () use ($form, $editor)
		{
			$tp = e107::getParser();

			foreach ($form->textsInDoubt() as $row)
			{
				foreach (array($row, '[html]'.$row.'[/html]') as $stored)
				{
					$page = $form->asTheBrowserHasIt($tp->toHTML($stored, true, 'BODY'));
					$box = $form->editorBox($form->modelOf(array('body' => $stored)));
					$text = $form->textOfBox($box);
					$ways = array($text, $editor->toDB($form->asTheBrowserHasIt($editor->toHTML($text))));

					$form->assertTrue($tp->isInDoubt($stored), $stored);
					$form->assertStringContainsString('e-wysiwyg', $box, $stored);

					foreach ($ways as $posted)
					{
						$saved = $tp->toDB($form->asABrowserPosts($posted));

						$form->assertSame($page, $form->asTheBrowserHasIt($tp->toHTML($saved, true, 'BODY')), $stored);
						$form->assertFalse($tp->isInDoubt($saved), $saved);
					}
				}
			}
		});
	}

	public function testTheEditorShowsTheSameReadingOfATextAsThePage()
	{
		$form = $this;
		$editor = $this->parserOfTheEditor();

		foreach (array(e_UC_PUBLIC, e_UC_NOBODY) as $class)
		{
			$this->whereEverybodyMayPostScript(function () use ($form, $editor)
			{
				$tp = e107::getParser();

				foreach ($form->textsInDoubt() as $stored)
				{
					$page = $form->asTheBrowserHasIt($tp->toHTML($stored, true, 'BODY'));
					$text = $form->textOfBox($form->editorBox($form->modelOf(array('body' => $stored))));

					$form->assertTrue($tp->isInDoubt($stored), $stored);
					$form->assertStringNotContainsString('onclick="', $page);
					$form->assertSame($page, $form->asTheBrowserHasIt($editor->toHTML($text)), $stored);
				}
			}, $class);
		}
	}

	/**
	 * What somebody has just typed isn't decoded once more when the form comes back.
	 */
	public function testAnEditorBoxShowsAPostedTextAsItWasTyped()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$typed = 'a &quot;b&quot; '.uniqid('c');
			$model = $form->modelOf(array('body' => 'stored'));
			$model->setPostedData(array('body' => $typed));

			$shown = '>'.htmlspecialchars($typed, ENT_QUOTES).'</textarea>';
			$form->assertStringContainsString($shown, $form->editorBox($model));

			$again = htmlspecialchars($typed.' again', ENT_QUOTES);
			$_POST['ue'] = array('user_text' => $typed.' again');

			try
			{
				$form->assertStringContainsString('>'.$again.'</textarea>', e107::getForm()->bbarea('ue[user_text]', $again));
			}
			finally
			{
				unset($_POST['ue']);
			}

			$form->assertStringNotContainsString('>'.$again.'</textarea>', e107::getForm()->bbarea('ue[user_text]', $again));

			$_POST['ue'] = array('user_text' => '&amp;quot; as it came');

			try
			{
				$form->assertStringContainsString('>&amp;quot; as it came</textarea>', e107::getForm()->bbarea('ue[user_text]', $_POST['ue']['user_text']));
			}
			finally
			{
				unset($_POST['ue']);
			}
		});
	}

	/**
	 * usersettings.php and submitnews.php remove the posted fields once they are saved, and go on to print their boxes.
	 */
	public function testAnEditorBoxOpensAfterAPageHasRemovedThePostedFields()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$posted = $_POST;
			unset($_POST);

			try
			{
				$form->assertStringContainsString('>one</textarea>', e107::getForm()->bbarea('signature', 'one'));
			}
			finally
			{
				$_POST = $posted;
			}
		});
	}

	public function testAnEditorBoxSaysWhyItShowsSource()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$box = $form->editorBox($form->modelOf(array('body' => '[html]<p onclick=&quot;a()&quot;>one</p>[/html]')));

			$form->assertStringContainsString('shown as source code', $box);
			$form->assertStringContainsString('before you save', $box);
		});
	}

	public function testATextWithScriptStaysInTheRichTextEditorForSomebodyWhoMayNotPostIt()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$form->assertStringContainsString('e-wysiwyg', $form->editorBox($form->modelOf(array('body' => '[html]<p onclick=&quot;a()&quot;>one</p>[/html]'))));
		}, e_UC_NOBODY);
	}

	/**
	 * What a member sent in or keeps in their profile, and a text the page may have changed, go to the rich-text editor, whoever opens them.
	 */
	public function testATextFromSomebodyElseStaysInTheRichTextEditor()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$frm = e107::getForm();
			$text = '[html]<p onclick=&quot;'.uniqid('a').'()&quot;>one</p>[/html]';

			$form->assertStringContainsString('e-wysiwyg', $frm->bbarea('body', htmlspecialchars(e107::getParser()->htmlAsWritten($text), ENT_QUOTES)));
			$form->assertStringContainsString('e-wysiwyg', $frm->bbarea('body', $frm->richTextValue($text, false)));
			$form->assertStringNotContainsString('e-wysiwyg', $frm->bbarea('body', $frm->richTextValue($text)));
			$form->assertStringContainsString('e-wysiwyg', e107::getUserExt()->renderElement(array('user_extended_struct_type' => EUF_RICHTEXTAREA, 'user_extended_struct_name' => 'about', 'user_extended_struct_values' => '', 'user_extended_struct_parms' => '', 'user_extended_struct_required' => 0), $text));
		});
	}

	public function testATextWithScriptIsShownAsSourceAgainWhenItsFormIsNotSaved()
	{
		$form = $this;
		$this->whereEverybodyMayPostScript(function () use ($form)
		{
			$model = $form->modelOf(array('body' => '[html]<p>stored</p>[/html]'));
			$model->setPostedData(array('body' => '[html]<p onclick="'.uniqid('a').'()">posted &lt;b&gt;</p>[/html]'));
			$box = $form->editorBox($model);

			$form->assertStringNotContainsString('e-wysiwyg', $box);
			$form->assertStringContainsString('posted &amp;lt;b&amp;gt;', $box);
		});
	}

	public function testAnEditorBoxOutsideTheRichTextEditorKeepsItsValue()
	{
		$editor = e107::wysiwyg(null, true);

		foreach(array('a%20b <b>' => array('wysiwyg' => true, 'post_html' => e_UC_NOBODY), 'a%20b &lt;b>' => array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC)) as $shown => $prefs)
		{
			$restorePrefs = $this->withCorePrefs($prefs + array('wysiwyg_list' => array('tinymce4' => 'TinyMce4')));
			e107::wysiwyg('bbcode');

			try
			{
				self::assertSame($shown, $this->editorBoxText(array('body' => 'a%20b &lt;b&gt;')), var_export($prefs, true));
				self::assertNull($this->_frm->richTextValue('a%20b &lt;b&gt;'), var_export($prefs, true));
			}
			finally
			{
				$restorePrefs();
				e107::wysiwyg($editor);
			}
		}
	}

	/**
	 * Somebody who may post HTML can save a form as it stands without a text in it becoming markup, or markup becoming text, a sample in a code block included.
	 *
	 * @dataProvider storedTexts
	 * @param string $stored
	 * @param string $shown the box's content as the browser reads it
	 */
	public function testAPlainBoxSavedAsItStandsKeepsATextAText($stored, $shown)
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			foreach(array('text', 'textarea', 'bbarea', 'hidden') as $type)
			{
				self::assertSame($shown, $this->shownInPlainBox($stored, $type, 'str', true), $type);
			}

			self::assertSame($shown, html_entity_decode($this->_frm->plainTextValue($stored, false, null, true), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'as a page outside the admin UI gives it');
			self::assertSame($stored, e107::getParser()->toDB($shown), 'saved as it stands');
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * What a member wrote is saved by the member's rights, and somebody who may post script saves it from a plain box as text again.
	 */
	public function testAMembersTextStaysATextInAPlainBox()
	{
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			foreach(array('<script>a();</script> <b onclick="a()">one</b>', '[html]<p onclick="a()">one</p>&lt;script&gt;a();&lt;/script&gt;[/html]', '&amp;lt;b onclick=&quot;a()&quot;&amp;gt;one') as $written)
			{
				$this->withPostClasses(e_UC_NOBODY, e_UC_NOBODY, function () use ($written, &$member)
				{
					$member = e107::getParser()->toDB($written);
				});
				$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($member)
				{
					foreach(array('text', 'textarea', 'bbarea', 'hidden', 'as a page outside the admin UI gives it') as $type)
					{
						$stored = $member;

						for($saves = 0; $saves < 3; $saves++)
						{
							$shown = strpos($type, ' ') === false ? $this->shownInPlainBox($stored, $type, 'str', true) : html_entity_decode($this->_frm->plainTextValue($stored, false, null, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
							$stored = e107::getParser()->toDB($shown);
							self::assertStringContainsString('one', $stored, $type);
							self::assertStringNotContainsString('<', $stored, $type);
						}
					}
				});
			}
		}
		finally
		{
			e107::wysiwyg($editor);
		}
	}

	public static function storedTexts()
	{
		return array(
			'a text that names a tag'          => array('Use &lt;b&gt; or &lt;/b&gt;', 'Use &lt;b> or &lt;/b>'),
			'signs and quotes'                 => array('5 &lt; 6 &amp; &quot;7&quot; &gt; 6 &lt;', '5 < 6 & "7" > 6 <'),
			'markup beside a text naming a tag' => array('<b>Bold</b> is &lt;b&gt;', '<b>Bold</b> is &lt;b>'),
			'a code block'                     => array('[code]&lt;b&gt;x&lt;/b&gt;[/code] is &lt;b&gt;', '[code]<b>x</b>[/code] is &lt;b>'),
			'a code block nothing closes'      => array('[code]&lt;b&gt; [b]x[/b]', '[code]&lt;b> [b]x[/b]'),
			'a code block with another closer' => array('[code]a[0]&lt;b [/code2] &lt;b&gt;[/code]', '[code]a[0]<b [/code2] <b>[/code]'),
		);
	}

	/**
	 * A browser drops the line breaks of a one-line box, saving drops control characters, and the boxes differ in the character references they leave as written.
	 *
	 * @dataProvider textsWithCharactersThatGoMissing
	 * @param string $stored
	 */
	public function testAPlainBoxKeepsATextATextWhateverIsDroppedOnTheWay($stored)
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$tp = e107::getParser();

			foreach(array('any box' => false, 'a box saved whole' => true) as $kind => $savedWhole)
			{
				$text = $this->_frm->plainTextValue($stored, false, null, $savedWhole);
				$boxes = array('a box that prints it as it is' => $text, 'a box that prints it as an attribute value' => $tp->attributeValue($text), 'a box filled through toForm()' => $this->_frm->plainTextValue($stored, true, null, $savedWhole));

				foreach($boxes as $box => $printed)
				{
					$boxes[$box] = html_entity_decode($printed, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				}

				foreach(array('text', 'textarea', 'bbarea', 'hidden') as $type)
				{
					$boxes[$type] = $this->shownInPlainBox($stored, $type, 'str', $savedWhole);
				}

				foreach($boxes as $box => $shown)
				{
					self::assertStringNotContainsString('<', $tp->toDB($shown), $kind.', '.$box);
					self::assertStringNotContainsString('<', $tp->toDB(str_replace(array("\r", "\n"), '', $shown)), $kind.', '.$box.', without its line breaks');
				}
			}
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	public static function textsWithCharactersThatGoMissing()
	{
		return array(
			'a control character as a percent code' => array('Use %1Cb&gt; or %1%1CCb&gt;'),
			'a line break after the sign'           => array("Use &lt;\nb&gt;"),
			'a percent-coded line break'            => array('Use &lt;%0Ab&gt;'),
			'a code block closed behind a bracket'  => array('[code][x [/code]&lt;b&gt;x&lt;/b&gt;[/code]'),
			'a line break in a closing code'        => array('[code]x[/co%0Ade]&lt;b&gt;[/code]'),
			'a numbered line break there'           => array('[code]x[/co&#13;de]&lt;b&gt;[/code]'),
			'a control character there'             => array('[code]x[/co%01de]&lt;b&gt;[/code]'),
			'a closing code with a named bracket'   => array('[code]x[/code] [code]&lt;b&gt;%26lsqb;/code]'),
			'a closing code with a named slash'     => array('[code]x[%26sol;code] [code]&lt;b&gt;[/code]'),
			'a numbered bracket, no semicolon'      => array('[code]x[/code] [code]&lt;b&gt;%26#91/code]'),
			'a named bracket as saved long ago'     => array('[code]x[/code] [code]&lt;b&gt;&lsqb;/code]'),
			'a named bracket before the tag'        => array('[code]x&lsqb;/code]&lt;b&gt;[/code]'),
			'the same as a percent code'            => array('[code]x%26lsqb;/code]&lt;b&gt;[/code]'),
			'and a numbered control character'      => array('[code]x[/co&#1;de] [code]&lt;b&gt;&lsqb;/code]'),
		);
	}

	/**
	 * A save may split what a box holds, join it to another text or leave characters out, and a plugin's form need not say so.
	 *
	 * @dataProvider textsASaveCuts
	 * @param string $stored
	 */
	public function testAPlainBoxKeepsATextATextHoweverItsSaveCutsIt($stored)
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$tp = e107::getParser();
			$boxes = array('a box that prints it as it is' => $this->_frm->plainTextValue($stored), 'a box filled through toForm()' => $this->_frm->plainTextValue($stored, true));

			foreach($boxes as $box => $printed)
			{
				$boxes[$box] = html_entity_decode($printed, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}

			foreach(array('text', 'textarea', 'bbarea', 'hidden', 'tags') as $type)
			{
				$boxes[$type] = $this->shownInPlainBox($stored, $type);
			}

			foreach($boxes as $box => $shown)
			{
				$saves = explode('^', $shown);
				$saves[] = $shown.'b>';
				$saves[] = '[/code]'.$shown;
				$saves[] = str_replace(' ', '', $shown);
				$saves[] = str_replace('[/code]', '', $shown);

				foreach($saves as $posted)
				{
					self::assertStringNotContainsString('<', $tp->toDB($posted), $box.': '.$posted);
				}
			}
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	public static function textsASaveCuts()
	{
		return array(
			'a code block' => array('[code]&lt;b&gt;x&lt;/b&gt;^[/code]'),
			'a comparison' => array('a &lt; b&gt; c'),
			'a last sign'  => array('b&gt; &lt;'),
		);
	}

	/**
	 * A browser reads the name lt in a text area even where more letters follow it.
	 */
	public function testAPlainBoxWritesOutEveryNameThatBeginsWithLt()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));

		try
		{
			foreach(array('lt', 'LT', 'ltb', 'ltimes', 'ltri', 'lthree', 'ltx1') as $name)
			{
				foreach(array('', ';') as $end)
				{
					self::assertSame('Use &amp;'.$name.$end.'b', $this->_frm->plainTextValue('Use &'.$name.$end.'b'), $name.$end);
					self::assertSame('Use %26'.$name.$end.'b', $this->_frm->plainTextValue('Use %26'.$name.$end.'b', true), $name.$end.', as a percent code');
				}
			}

			foreach(get_html_translation_table(HTML_ENTITIES, ENT_QUOTES | ENT_HTML5) as $characters => $reference)
			{
				if(strpos($characters, '<') !== false && $characters !== "<\xE2\x83\x92")
				{
					self::assertSame('&lt;', $reference, 'no other name stands for the sign alone');
				}
			}
		}
		finally
		{
			$restorePrefs();
		}
	}

	public function testAPlainBoxKeepsATextWrittenForEachLanguageAText()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			foreach(array('text', 'textarea', 'bbarea') as $type)
			{
				$texts = array(e_LANGUAGE => 'Use &lt;b&gt;', 'Klingon' => 'Qapla');

				foreach(array('unpacked' => $texts, 'serialize()' => serialize($texts)) as $format => $stored)
				{
					$model = new e_admin_model();
					$model->setData(array('body' => $stored));
					$fields = array('body' => array('title' => 'Body', 'type' => $type, 'data' => 'array', 'multilan' => true));
					$form = $this->_frm->renderCreateFieldset('plain-box', array('fields' => $fields), $model);

					self::assertSame(array('Use &lt;b>'), $this->attributesOf($form, '//input[@name="body['.e_LANGUAGE.']"]/@value | //textarea[@name="body['.e_LANGUAGE.']"]'), $type.', '.$format);
				}
			}
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * A row may hold its array as JSON, as var_export() writes it or in PHP's own format; the texts are saved one by one, so no code block reaches from one into another.
	 */
	public function testAFieldThatHoldsAnArrayOpensWholeAndItsTextsStayTexts()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$array = array('tag' => 'Use &lt;b&gt;, &quot;é&quot;', 'sample' => '[code]&lt;b&gt;[/code]', 'block' => array('[code]', '&#60;i&gt; &amp; <u>x</u>', 3 => '[/code]'), 'number' => 5, 'on' => true, 'none' => null);
			$shown = array('tag' => 'Use &lt;b>, "é"', 'sample' => '[code]&lt;b>[/code]', 'block' => array('[code]', '&#60;i> & <u>x</u>', 3 => '[/code]'), 'number' => 5, 'on' => true, 'none' => null);

			$formats = array(
				'JSON'                           => json_encode($array),
				'JSON without a plain ampersand' => json_encode($array, JSON_HEX_AMP),
				'var_export()'                   => var_export($array, true),
				'serialize()'                    => serialize($array),
			);

			foreach($formats as $format => $stored)
			{
				self::assertSame($shown, json_decode($this->shownInPlainBox($stored, 'method', 'array'), true), $format);
				self::assertSame($array, json_decode($this->shownInPlainBox($stored, 'hidden', 'json'), true), $format.', in a hidden box, which prints it as it is');
			}

			$stored = serialize(array('&quot;no&quot; <u>x</u>', serialize(array('Use &lt;b&gt;'))));

			self::assertSame(array('"no" <u>x</u>', array('Use &lt;b>')), json_decode($this->shownInPlainBox($stored, 'method', 'array'), true), 'an array inside an array');
			self::assertSame(array('Use &lt;b>'), json_decode($this->shownInPlainBox(serialize(array('Use &lt;b&gt;'))."\n", 'method', 'array'), true), 'a line break after the array');

			$text = 'Use &lt;b&gt;';
			$twice = array(&$text, &$text);

			self::assertSame(array('Use &lt;b>', 'Use &lt;b>'), json_decode($this->shownInPlainBox(serialize($twice), 'method', 'array'), true), 'a text that refers to another');
			$itself = 'a:1:{i:0;a:1:{i:0;R:2;}}';
			self::assertSame(@e107::unserialize($itself), json_decode(@$this->shownInPlainBox($itself, 'method', 'array'), true), 'an array that refers to itself');
			self::assertSame('', $this->shownInPlainBox('', 'text', 'json'), 'no array yet');
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * A field the form shows without an input of its own keeps what is stored when the form is saved.
	 */
	public function testAFieldTheFormOnlyShowsIsPostedAsItIsStored()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			$fields = array(
				'read-only'                  => array('type' => 'text', 'readonly' => 1),
				'read-only editor box'       => array('type' => 'bbarea', 'readonly' => true),
				'read-only choice'           => array('type' => 'dropdown', 'readonly' => 2, 'writeParms' => array('optArray' => array('a' => 'A'))),
				'choice that has no options' => array('type' => 'dropdown', 'writeParms' => array('optArray' => 'a=A')),
			);

			foreach($fields as $kind => $field)
			{
				foreach(array('Use &lt;b&gt;, &quot;5&quot; &lt; 6 &amp;amp; 7', '[code]&lt;b&gt;[/code] &lt;i&gt;', '[html]<p>Use &lt;b&gt;</p>[/html]') as $stored)
				{
					self::assertSame($stored, $this->postedWhereOnlyShown($stored, $field), $kind);
					self::assertSame($stored, e107::getParser()->toDB($this->postedWhereOnlyShown($stored, $field + array('savedWhole' => true))), $kind.', saved whole');
				}
			}

			$stored = 'Use &lt;b&gt; &amp; &quot;x&quot;';

			self::assertStringContainsString('Use &lt;b&gt; &amp; "x"', $this->fieldsetOf($stored, array('type' => 'text', 'readonly' => 1)), 'the page shows the text as it is read');

			$texts = array(e_LANGUAGE => $stored, 'Klingon' => 'Qapla');

			foreach(array('unpacked' => $texts, 'serialize()' => serialize($texts)) as $format => $array)
			{
				self::assertSame($stored, $this->postedWhereOnlyShown($array, array('type' => 'text', 'data' => 'array', 'multilan' => true, 'readonly' => 2), 'body['.e_LANGUAGE.']'), $format);
				self::assertSame($stored, $this->postedWhereOnlyShown($array, array('type' => 'checkboxes', 'data' => 'array', 'readonly' => 2), 'body['.e_LANGUAGE.']'), $format.', each element in a box');
			}
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * The data types code, json and safestr are saved in ways of their own, which a validation rule changes again. What the model holds decides, not the declaration.
	 */
	public function testACodeJsonOrSafestrFieldKeepsItsTextWhoeverSavesTheForm()
	{
		$texts = array('Use &lt;b&gt;x&lt;/b&gt;', 'R&amp;D, 5 &lt; 6', '[code]&lt;b&gt;x[/code]', '[code]x[/code] &lt;i&gt; %26lt;u&gt;');
		$fields = array(
			'safestr with a rule'               => array('data' => 'safestr', 'modelRule' => 'required'),
			'safestr with an optional rule'     => array('data' => 'safestr', 'modelRule' => 'optional'),
			'safestr that the model has as str' => array('data' => 'safestr', 'modelType' => 'str'),
			'safestr that the model lacks'      => array('data' => 'safestr', 'modelType' => null),
			'code'                              => array('data' => 'code'),
			'code with a rule'                  => array('data' => 'code', 'modelRule' => 'required'),
			'code with an optional rule'        => array('data' => 'code', 'modelRule' => 'optional'),
			'json'                              => array('data' => 'json', 'multilan' => true),
			'json, its rule not in the model'   => array('data' => 'json', 'multilan' => true, 'validate' => true),
			'json that is declared as str'      => array('data' => 'str', 'multilan' => true, 'modelType' => 'json'),
		);
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			foreach(array('may post HTML' => e_UC_PUBLIC, 'may not post HTML' => e_UC_NOBODY) as $who => $class)
			{
				$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => $class));

				try
				{
					foreach($fields as $kind => $field)
					{
						foreach($texts as $stored)
						{
							foreach(array(false, 1) as $readonly)
							{
								$rows = $this->rowsOfUnchangedSaves($stored, $field + array('type' => 'text', 'readonly' => $readonly, 'savedWhole' => true));
								$case = $who.', '.$kind.($readonly ? ', read-only' : '').': '.$stored;

								self::assertSame($rows[1], $rows[2], $case);
								self::assertSame(0, preg_match('/<[a-z]/', $rows[2]), $case);

								if($readonly && (strpos($kind, 'json') === 0 || ($kind === 'code' && $class === e_UC_PUBLIC)))
								{
									self::assertSame($stored, $rows[2], $case);
								}
							}
						}
					}
				}
				finally
				{
					$restorePrefs();
				}
			}

			$form = $this->fieldsetOf(json_encode(array(e_LANGUAGE => 'R&amp;D &quot;x&quot;')), array('data' => 'json', 'multilan' => true, 'modelType' => 'str', 'type' => 'text'));

			self::assertSame(array('R&D "x"'), $this->attributesOf($form, '//input[@name="body['.e_LANGUAGE.']"]/@value'), 'json that the model has as str');
		}
		finally
		{
			e107::wysiwyg($editor);
		}
	}

	/**
	 * @param string $stored
	 * @param array  $field the field's declaration
	 * @return string[] what is stored after each of three saves that change nothing; a browser posts a one-line box without line breaks
	 */
	private function rowsOfUnchangedSaves($stored, array $field)
	{
		$rows = array();
		$language = empty($field['multilan']) ? '' : '['.e_LANGUAGE.']';

		for($save = 0; $save < 3; $save++)
		{
			$form = $this->fieldsetOf($language ? array(e_LANGUAGE => $stored) : $stored, $field);
			$boxes = $this->attributesOf($form, '//input[@name="body'.$language.'"]/@value');
			self::assertCount(1, $boxes, $form);

			$model = $this->modelThatSaves($field);
			$model->setPostedData('other', 'Aragon');
			$posted = str_replace(array("\r", "\n"), '', $boxes[0]);
			$model->setPostedData('body', $language ? array(e_LANGUAGE => $posted) : $posted);
			$model->mergePostedData(false, true, true);

			$row = $model->getData('body');
			$stored = $language ? e107::unserialize($row) : $row;
			$stored = $language ? $stored[e_LANGUAGE] : $stored;
			$rows[] = $stored;
		}

		return $rows;
	}

	/**
	 * @param array $field the declaration of the field body; 'modelType' is the data type the model holds for it instead, null for a model without any, and 'modelRule' is 'required' or 'optional'
	 * @return e_admin_model with a rule for another field in any case
	 */
	private function modelThatSaves(array $field)
	{
		$type = array_key_exists('modelType', $field) ? $field['modelType'] : varset($field['data'], 'str');
		$held = varset($field['modelRule']);
		$rule = array('str', '1:', 'Body', '');

		$model = new e_admin_model();
		$model->setDataFields($type === null ? array() : array('body' => $type, 'other' => 'str'));
		$model->setValidationRules(array('other' => $rule) + ($held === 'required' ? array('body' => $rule) : array()));
		$model->setOptionalRules($held === 'optional' ? array('body' => $rule) : array());

		return $model;
	}

	public function testAReadOnlyFieldInModeThreeIsShownAndNotPosted()
	{
		foreach(array('text', 'textarea', 'hidden', 'email') as $type)
		{
			$form = $this->fieldsetOf('Aragon', array('type' => $type, 'readonly' => 3, 'writeParms' => array('show' => 1)));

			self::assertStringContainsString('Aragon', $form, $type);
			self::assertSame(array(), $this->attributesOf($form, '//*[@name]/@name'), $type);
		}
	}

	public function testAReadOnlyFieldShowsWhatItIsGivenToShow()
	{
		$field = array('type' => 'textarea', 'readonly' => 3);

		self::assertSame('Aragon', $this->_frm->renderElement('body', 'Tea', $field + array('shown' => 'Aragon')));
		self::assertEmpty($this->_frm->renderElement('body', 'Tea', $field + array('shown' => null)));
	}

	/**
	 * @param mixed $stored
	 * @param array $field the field's declaration
	 * @return string the form's fieldset with that one field, named body
	 */
	private function fieldsetOf($stored, array $field)
	{
		$model = $this->modelThatSaves($field);
		$model->setData(array('body' => $stored));

		return $this->_frm->renderCreateFieldset('only-shown', array('fields' => array('body' => $field + array('title' => 'Body', 'data' => 'str'))), $model);
	}

	/**
	 * @param mixed  $stored
	 * @param array  $field the field's declaration
	 * @param string $name  the hidden box's name
	 * @return string what the browser posts for it
	 */
	private function postedWhereOnlyShown($stored, array $field, $name = 'body')
	{
		$posted = $this->attributesOf($this->fieldsetOf($stored, $field), '//input[@type="hidden"][@name="'.$name.'"]/@value');

		self::assertCount(1, $posted, 'one hidden box, '.$name);

		return $posted[0];
	}

	public function testAPlainBoxShowsATextAsEverToSomebodyWhoMayNotPostHtml()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_NOBODY));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			self::assertSame('Use <b>', $this->shownInPlainBox('Use &lt;b&gt;', 'text'));
			self::assertSame('Use &lt;b&gt;', $this->_frm->plainTextValue('Use &lt;b&gt;'));
			self::assertSame(array('Use <b>', '"no"'), json_decode($this->shownInPlainBox(serialize(array('Use &lt;b&gt;', '&quot;no&quot;')), 'method', 'array'), true));
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * Whoever opens a form has posted nothing yet, so the form says nothing about what they may post.
	 */
	public function testAFormHoldingScriptAndACodeBlockOpensWithoutAWarning()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);
		$this->holdScriptAccess();

		try
		{
			e107::getMessage()->reset('warning', 'default', true);
			$stored = '<script>a()</script> [code]&lt;b&gt;[/code]';

			self::assertSame('<script>a()</script> [code]<b>[/code]', $this->shownInPlainBox($stored, 'textarea', 'str', true));
			self::assertEmpty(e107::getMessage()->get('warning', 'default', true));

			e107::getParser()->toDB($stored);
			self::assertNotEmpty(e107::getMessage()->get('warning', 'default', true), 'saving it warns');
		}
		finally
		{
			e107::getMessage()->reset('warning', 'default', true);
			$this->restoreScriptAccess();
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	public function testAPlainBoxShowsAnHtmlTextAsItsSource()
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => false, 'post_html' => e_UC_PUBLIC));
		$editor = e107::wysiwyg(null, true);
		e107::wysiwyg(false);

		try
		{
			self::assertSame('[html]<p title="x">&lt;b&gt;</p>[/html]', $this->shownInPlainBox('[html]<p title=&quot;x&quot;>&lt;b&gt;</p>[/html]', 'textarea'));
			self::assertSame('%3Cb%3E', $this->shownInPlainBox('%3Cb%3E', 'text'));
			self::assertSame('Use <b>', $this->shownInPlainBox('Use &lt;b&gt;', 'text', 'safestr'), 'a field that is not saved as HTML');
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	public function testAChoiceStaysChosenWhateverItsKeySpells()
	{
		$restorePrefs = $this->withCorePrefs(array('post_html' => e_UC_PUBLIC));

		try
		{
			foreach(array('dropdown' => ' selected=', 'radio' => ' checked=', 'checkboxes' => ' checked=') as $type => $chosen)
			{
				$model = new e_admin_model();
				$model->setData(array('size' => 'a &lt;b'));
				$fields = array('size' => array('title' => 'Size', 'type' => $type, 'data' => 'str', 'writeParms' => array('optArray' => array('a <b' => 'Small', 'b' => 'Large'), 'useKeyValues' => 1)));

				self::assertSame(1, substr_count($this->_frm->renderCreateFieldset('choice', array('fields' => $fields), $model), $chosen), $type);
			}
		}
		finally
		{
			$restorePrefs();
		}
	}

	/**
	 * @return string[][] texts that hold a sign written as a code
	 */
	public function storedTextsWithCodes()
	{
		return array(
			array('10%ab 50 Euro'),
			array('100%25 wool'),
			array('My%20file.pdf'),
			array('page.php?a=b%26c%3Dd'),
			array('/%C3%BCber'),
			array('%27 %22 %3C'),
		);
	}

	/**
	 * A percent sign with two digits or letters after it shows and is saved as it is stored.
	 *
	 * @dataProvider storedTextsWithCodes
	 */
	public function testAPlainBoxKeepsAPercentCodeAsStored($stored)
	{
		$editor = e107::wysiwyg(null, true);

		try
		{
			foreach(array(e_UC_PUBLIC, e_UC_NOBODY) as $class)
			{
				$this->withPostClasses($class, e_UC_NOBODY, function () use ($stored, $class)
				{
					foreach(array('str', 'safestr') as $data)
					{
						foreach(array('text', 'textarea', 'tags') as $type)
						{
							e107::wysiwyg(false);
							self::assertSame($stored, $this->shownInPlainBox($stored, $type, $data), "$type, $data, $class");
						}

						self::assertSame(array($stored, $stored, $stored), $this->rowsOfUnchangedSaves($stored, array('type' => 'text', 'data' => $data)), "$data, $class");
					}
				});
			}
		}
		finally
		{
			e107::wysiwyg($editor);
		}
	}

	/**
	 * @return string[][] a stored text with a part that is commented out or kept in a title
	 */
	public function storedTextsWithAPartThatIsNotShown()
	{
		return array(
			array('Print <!-- --&gt;<button onclick=&quot;print()&quot;>Print</button>-->'),
			array('Print <!-- --&#62;<button onclick=&quot;print()&quot;>Print</button>-->'),
			array('Print <a href=&quot;page.php?b=%22%20onclick=%22print()&quot;>this page</a>'),
			array('<p onclick=&quot;print()&quot;>All</p> <!-- --&gt;<button onclick=&quot;print()&quot;>Print</button>-->'),
			array('Shop <!-- --&gt;<p>Old price</p>-->'),
			array('Shop <!-- --!&gt;<form action=&quot;shop.php&quot;><p>Order</p></form>-->'),
			array('<b>Shop</b> <!-- a -> b &gt; c, [b]new[/b] --> 5 &gt; 3'),
		);
	}

	/**
	 * What is commented out, or belongs to an address, does so after a save too.
	 *
	 * @dataProvider storedTextsWithAPartThatIsNotShown
	 */
	public function testAPlainBoxKeepsAPartThatIsNotShownWhereItIs($stored)
	{
		$editor = e107::wysiwyg(null, true);

		try
		{
			$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($stored)
			{
				e107::wysiwyg(false);
				self::assertSame(array($stored, $stored, $stored), $this->rowsOfUnchangedSaves($stored, array('type' => 'text')));
			});
		}
		finally
		{
			e107::wysiwyg($editor);
		}
	}

	/**
	 * @param string $stored
	 * @return string[] what three saves of an unchanged one-line box store, one after the other, then what one of a text area stores
	 */
	private function rowsOfSavesInEachBox($stored)
	{
		$rows = $this->rowsOfUnchangedSaves($stored, array('type' => 'text'));
		$rows[] = e107::getParser()->toDB($this->shownInPlainBox($stored, 'textarea'));

		return $rows;
	}

	/**
	 * @return string[][] a stored text with something in a comment that a box decodes, or that a one-line box or a save drops
	 */
	public function storedTextsWithAComment()
	{
		return array(
			array("Shop <!-- --\n><form action=&quot;shop.php&quot;><p>Order</p></form>-->"),
			array("Shop <!-- -\r\n-><p>Old price</p>-->"),
			array('Shop <!-- --&#13;><p>Old price</p>-->'),
			array('Shop <!-- --&gt;<p>Old price</p>-->'),
			array('Shop <!-- -&#45;><p>Old price</p>-->'),
			array('Shop <!-- --&#x21;><p>Old price</p>-->'),
			array('Shop <!-- --[p][/p]><p>Old price</p>-->'),
			array('Shop <!-- --[p]0[/p]><p>Old price</p>-->'),
			array('Shop <noscript><!-- --&gt;<p>Old price</p>--></noscript>'),
		);
	}

	/**
	 * @dataProvider storedTextsWithAComment
	 */
	public function testAPlainBoxKeepsWhatIsCommentedOutHidden($stored)
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($stored)
		{
			foreach($this->rowsOfSavesInEachBox($stored) as $row)
			{
				self::assertSame(0, preg_match('~<(?:p|form)\b~', preg_replace('~<!--.*?--!?>~s', '', $row)), $row);
			}
		});
	}

	/**
	 * @return string[][] a stored text whose box shows a code as it is stored
	 */
	public function storedTextsWithACodeInATag()
	{
		return array(
			array('<a href=&quot;&amp;#106;ournal.php&quot;>Journal</a>'),
			array('<!-- a &gt; b &amp; c --><b>Prices</b>'),
		);
	}

	/**
	 * @dataProvider storedTextsWithACodeInATag
	 */
	public function testAPlainBoxKeepsACodeInATagOrAComment($stored)
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($stored)
		{
			self::assertSame(array($stored), array_values(array_unique($this->rowsOfSavesInEachBox($stored))));
		});
	}

	public function testATextAreaShowsAWholePageAsItIsStored()
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function ()
		{
			$stored = "<html><body class=&quot;home&quot;><h1>Prices</h1></body>\n</html>\nBread and rolls";

			self::assertSame(e107::getParser()->htmlAsWritten($stored), $this->shownInPlainBox($stored, 'textarea'));
		});
	}

	/**
	 * @return string[][] a stored page with a comment that a save writes in another way
	 */
	public function storedPagesWithAComment()
	{
		return array(
			array("<h2>Offers</h2>\n<!--\n<p>last week</p>\n-->\n<table border=0\nwidth=100%><tr><td>Lamp</td></tr></table>"),
			array('<h2>Offers</h2><!-- [img:width=100]old.png[/img] --><p>New <b>lamps</b></p>'),
			array('<h2>Offers</h2><!-- [p] last week [/p] --><p>New <b>lamps</b></p>'),
		);
	}

	/**
	 * @dataProvider storedPagesWithAComment
	 */
	public function testABoxShowsTheTagsOfAPageWithAComment($stored)
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($stored)
		{
			$drawnByItself = html_entity_decode($this->_frm->plainTextValue($stored, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');

			foreach(array($this->shownInPlainBox($stored, 'text'), $this->shownInPlainBox($stored, 'textarea'), $drawnByItself) as $shown)
			{
				self::assertStringStartsWith('<h2>Offers</h2>', $shown);
			}
		});
	}

	public function testAOneLineBoxShowsASpaceForALineBreakInATag()
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function ()
		{
			$stored = "<table border=0\nwidth=100%><tr><td>Prices</td></tr></table>";

			self::assertSame('<table border=0 width=100%><tr><td>Prices</td></tr></table>', $this->shownInPlainBox($stored, 'text'));
			self::assertSame($stored, $this->shownInPlainBox($stored, 'textarea'));
		});
	}

	public function testATextAreaShowsTheTagsOfAPageWithAnAttributeOnALineOfItsOwn()
	{
		$this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function ()
		{
			$stored = "<h2>Prices</h2>\n<p>See <b>all</b> <a href=&quot;#&quot;\nonclick=&quot;print()&quot;>here</a></p>";

			self::assertSame("<h2>Prices</h2>\n<p>See <b>all</b> <a href=\"#\"\nonclick=\"print()\">here</a></p>", $this->shownInPlainBox($stored, 'textarea'));
		});
	}

	public function testAReadOnlyFieldKeepsAPercentCodeAsStored()
	{
		foreach(array('str', 'safestr') as $data)
		{
			$field = array('type' => 'text', 'data' => $data, 'readonly' => true);

			foreach(array('10%ab 50 Euro', 'a%20b') as $stored)
			{
				self::assertSame($stored, $this->postedWhereOnlyShown($stored, $field), $data);
				self::assertStringContainsString($stored, strip_tags($this->fieldsetOf($stored, $field)), $data);
			}
		}
	}

	/**
	 * @param string $stored
	 * @param string $type the field's type
	 * @param string $data the field's data type; the model holds none for an array, and so gives it as it is stored
	 * @param bool   $savedWhole as the field declares it
	 * @return string the field's value in a create form, as the browser reads it
	 */
	private function shownInPlainBox($stored, $type, $data = 'str', $savedWhole = false)
	{
		$model = $this->modelThatSaves(array('data' => $data) + (in_array($data, array('array', 'json'), true) ? array('modelType' => null) : array()));
		$model->setData(array('body' => $stored));

		$fields = array('body' => array('title' => 'Body', 'type' => $type, 'data' => $data, 'savedWhole' => $savedWhole, 'method' => 'ArrayFieldProbe::draw'));
		$form = $this->_frm->renderCreateFieldset('plain-box', array('fields' => $fields), $model);

		self::assertSame(1, preg_match("/<textarea name='body'[^>]*>([^<]*)<\/textarea>|<input type='(?:text|hidden)' name='body' value='([^']*)'/", $form, $match), "the form has no such box:\n".$form);

		return html_entity_decode(end($match), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	/**
	 * @param callable $test
	 * @param int      $class who may post script
	 * @return void
	 */
	private function whereEverybodyMayPostScript($test, $class = e_UC_PUBLIC)
	{
		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => true, 'wysiwyg_list' => array('tinymce4' => 'TinyMce4')));
		$editor = e107::wysiwyg(null, true);

		try
		{
			$this->withPostClasses(e_UC_PUBLIC, $class, $test);
		}
		finally
		{
			e107::wysiwyg($editor);
			$restorePrefs();
		}
	}

	/**
	 * @param array $data
	 * @return e_admin_model
	 */
	public function modelOf(array $data)
	{
		$model = new e_admin_model();
		$model->setData($data);

		return $model;
	}

	/**
	 * @param e_admin_model $model
	 * @return string the form's editor box for the model's body
	 */
	public function editorBox($model)
	{
		return $this->_frm->renderCreateFieldset('editor-box', array('fields' => array('body' => array('title' => 'Body', 'type' => 'bbarea', 'data' => 'str'))), $model);
	}

	/**
	 * @param array  $data  the model's data
	 * @param array  $field the editor box's declaration, beyond its type
	 * @param string $name  the box's name in the form
	 * @return string the box's content as the browser reads it
	 */
	public function editorBoxText(array $data, array $field = array(), $name = 'body')
	{
		$model = new e_admin_model();
		$model->setData($data);

		if(isset($field['data']) && $field['data'] !== 'str')
		{
			$model->setDataFields(array('body' => $field['data']));
		}

		$fields = array('body' => $field + array('title' => 'Body', 'type' => 'bbarea', 'data' => 'str'));

		return $this->textOfBox($this->_frm->renderCreateFieldset('editor-box', array('fields' => $fields), $model), $name);
	}

	/**
	 * @param string $form
	 * @param string $name the box's name in the form
	 * @return string the box's content as the browser reads it
	 */
	public function textOfBox($form, $name = 'body')
	{
		self::assertSame(1, preg_match('/<textarea name=\''.preg_quote($name, '/').'\'[^>]*>([^<]*)<\/textarea>/', $form, $match), "the form has no editor box:\n".$form);

		return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}


	/**
	 * A stored value that renderElement() decodes reaches a text box, an editor and a picker as text.
	 */
	public function testADecodedValueStaysText()
	{
		foreach(array('textarea', 'bbarea') as $type)
		{
			$result = $this->_frm->renderElement('n2q7c_'.$type, '&lt;/textarea&gt;&lt;svg onload=alert(1)&gt;', array('type' => $type));
			self::assertStringNotContainsString('<svg', $result, $type);

			$result = $this->_frm->renderElement('n2q7c_'.$type, 'Q&amp;A &lt;b&gt;', array('type' => $type));
			self::assertStringContainsString('>Q&amp;A &lt;b&gt;</textarea>', $result, $type);
		}

		$result = $this->_frm->renderElement('n2q7c_icon', 'x&#039; onerror=&#039;alert(1)&#039; y=&#039;.png', array('type' => 'icon'));
		self::assertStringNotContainsString("onerror='", $result, 'icon');

		$result = $this->_frm->renderElement('n2q7c_file', '&lt;img src=x onerror=alert(1)&gt;', array('type' => 'file'));
		self::assertStringNotContainsString('<img src=x', $result, 'file');

		$result = $this->_frm->renderElement('n2q7c_file', 'x&#039; accesskey=&#039;x&#039; onclick=&#039;alert(1)', array('type' => 'file'));
		self::assertStringNotContainsString("value='x' ", $result, 'file value');

		$result = $this->_frm->renderElement('n2q7c_hidden', '&lt;img src=x onerror=alert(1)&gt;', array('type' => 'hidden', 'writeParms' => array('show' => 1)));
		self::assertStringNotContainsString('<img src=x', $result, 'hidden shown');

		$result = $this->_frm->renderElement('n2q7c_hidden', '', array('type' => 'hidden', 'writeParms' => array('show' => 1, 'empty' => '<i>none</i>')));
		self::assertStringContainsString('<i>none</i>', $result, 'hidden placeholder');

		$result = $this->_frm->renderElement('n2q7c_append', 'Old &lt;img src=x onerror=alert(1)&gt;', array('type' => 'textarea', 'writeParms' => array('append' => 1)));
		self::assertStringNotContainsString('<img src=x', $result, 'appended');

		$result = $this->_frm->renderElement('n2q7c_ro', '&lt;img src=x onerror=alert(1)&gt;', array('type' => 'textarea', 'readonly' => 1));
		self::assertStringNotContainsString('<img src=x', $result, 'read-only');
	}

	/**
	 * Text a caller hands a text area as it is shows whole in the box and cannot end the box early.
	 */
	public function testTextareaContentCannotEndTheBox()
	{
		$value = "a</textarea><b>b</b></TEXTAREA\n>c &lt;/textarea&gt; d";
		$result = $this->_frm->textarea('n2q7c_raw', $value);

		self::assertTheBoxEndsOnce($result, '<b>b</b>');
		self::assertSame(1, preg_match('#^<textarea[^>]*>(.*)</textarea>$#s', $result, $content));
		self::assertSame(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), html_entity_decode($content[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		self::assertStringContainsString('c &lt;/textarea&gt; d</textarea>', $result);

		self::assertTheBoxEndsOnce($this->_frm->bbarea('n2q7c_rich', $value));
		self::assertTheBoxEndsOnce((new form())->form_textarea('n2q7c_old', 40, 5, $value));
	}

	/**
	 * Text-area content that is not a string is written as PHP writes it in a string.
	 */
	public function testTextareaContentTakesScalars()
	{
		self::assertSame('5', $this->_frm->asTextareaContent(5));
		self::assertSame('', $this->_frm->asTextareaContent(null));
	}

	/**
	 * A value renderElement() picks from a language array or a default reaches a text box encoded once.
	 */
	public function testALanguageValueOrDefaultIsEncodedOnce()
	{
		$result = $this->_frm->renderElement('n2q7c_ml', array(e_LANGUAGE => 'Tom &amp; Jerry &lt;b&gt;'), array('type' => 'textarea', 'multilan' => 1));
		self::assertStringContainsString('>Tom &amp; Jerry &lt;b&gt;</textarea>', $result);

		$result = $this->_frm->renderElement('n2q7c_def', '', array('type' => 'textarea', 'writeParms' => array('default' => 'A&amp;B')));
		self::assertStringContainsString('>A&amp;B</textarea>', $result);
	}

	public function testDatepicker()
	{
		$prevTimeZone = date_default_timezone_get();
		date_default_timezone_set('UTC');
		$time = strtotime('January 1st, 2023 1am');
		$actual = $this->_frm->datepicker('date_field',$time,'type=datetime&format=MM, dd, yyyy hh:ii');
		$expected = "<input class='tbox e-datetime input-xlarge form-control' type='text' size='40' id='e-datepicker-date-field' value='January, 01, 2023 01:00' data-date-unix ='true' data-date-format='MM, dd, yyyy hh:ii' data-date-ampm='false' data-date-language='en' data-date-firstday='0'     /><input type='hidden' name='date_field' id='date-field' value='1672534800' />";

		self::assertEquals($expected, $actual);

		// test timezone change...
		date_default_timezone_set('America/Phoenix');
		$actual = $this->_frm->datepicker('date_field',$time,'type=datetime&format=MM, dd, yyyy hh:ii');
		$expected = "<input class='tbox e-datetime input-xlarge form-control' type='text' size='40' id='e-datepicker-date-field' value='December, 31, 2022 18:00' data-date-unix ='true' data-date-format='MM, dd, yyyy hh:ii' data-date-ampm='false' data-date-language='en' data-date-firstday='0'     /><input type='hidden' name='date_field' id='date-field' value='1672534800' />";

		self::assertEquals($expected, $actual);
		date_default_timezone_set($prevTimeZone);
	}

			public function testUserlist()
			{
				$list = $this->_frm->userlist('name');
				self::assertStringContainsString("<option value='1'>" . \Helper\AdminLogin::ADMIN_USER . "</option>", $list);

			}

	public function testUserlistShowsANameThatNamesAConstantAsTheName()
	{
		$id = $this->haveMemberNamed('e_ROOT', 'e107tests_form_constant_name');

		self::assertStringContainsString("<option value='".$id."'>e_ROOT</option>", $this->_frm->userlist('name'));
		self::assertStringContainsString("<option value='".$id."'>e_ROOT</option>", $this->_frm->userlist('name', null, array('group' => 'class')));
	}
			public function testProgressBar()
			{
				$tests = array(
					0   => array('value' => '10/20',    'expected' => 'width: 50%'),
					1   => array('value' => '4/5',      'expected' => 'width: 80%'),
					2   => array('value' => '150/300',  'expected' => 'width: 50%'),
					3   => array('value' => '30%',      'expected' => 'width: 30%'),
					4   => array('value' => '30.4%',    'expected' => 'width: 30%'),
					5   => array('value' => '30.5%',    'expected' => 'width: 31%'),
					6   => array('value' => '0/0',    'expected' => 'width: 0%'),
				);

				foreach($tests as $var)
				{
					$result = $this->_frm->progressBar('progress', $var['value']);
					self::assertStringContainsString($var['expected'],$result);
				}

			}
			public function testCheckbox()
			{

				$result = $this->_frm->checkbox('name', 2, 2);
				$expected = "<input type='checkbox' name='name' value='2' id='name-2' class='form-check-input' checked='checked' />";
				self::assertEquals($expected,$result);

			}

			public function testCheckboxes()
			{
				$opts = array(
					1   => "one",
					2   => "two",
					3   => "three"
				);


				$result = $this->_frm->checkboxes('name', $opts, array(2=>'two'));
				$expected = "<div id='name-container' class='checkboxes checkbox' style='display:inline-block'><label class='checkbox form-check'><input type='checkbox' name='name[1]' value='1' id='name-1-1' class='form-check-input' /><span>one</span></label><label class='checkbox form-check'><input type='checkbox' name='name[2]' value='1' id='name-2-1' class='form-check-input' checked='checked' /><span>two</span></label><label class='checkbox form-check'><input type='checkbox' name='name[3]' value='1' id='name-3-1' class='form-check-input' /><span>three</span></label></div>";
				self::assertEquals($expected,$result);

				$result = $this->_frm->checkboxes('name', $opts, 2, array('useKeyValues'=> 1));
				$expected = "<div id='name-container' class='checkboxes checkbox' style='display:inline-block'><label class='checkbox form-check'><input type='checkbox' name='name[]' value='1' id='name-1' class='form-check-input' /><span>one</span></label><label class='checkbox form-check active'><input type='checkbox' name='name[]' value='2' id='name-2' class='form-check-input' checked='checked' /><span>two</span></label><label class='checkbox form-check'><input type='checkbox' name='name[]' value='3' id='name-3' class='form-check-input' /><span>three</span></label></div>";
				self::assertEquals($expected,$result);

				$result = $this->_frm->checkboxes('name', $opts, 'two', array('useLabelValues'=> 1));
				$expected= "<div id='name-container' class='checkboxes checkbox' style='display:inline-block'><label class='checkbox form-check'><input type='checkbox' name='name[]' value='one' id='name-one' class='form-check-input' /><span>one</span></label><label class='checkbox form-check active'><input type='checkbox' name='name[]' value='two' id='name-two' class='form-check-input' checked='checked' /><span>two</span></label><label class='checkbox form-check'><input type='checkbox' name='name[]' value='three' id='name-three' class='form-check-input' /><span>three</span></label></div>";
				self::assertEquals($expected,$result);

			}
	public function testSelect()
	{
		$this->_frm->__construct(true);
		$options = array('optDisabled'=>array('opt_2'));
		$selected =  'opt_3';
		$opt_array = array('opt_1'=>"Option 1", 'opt_2'=>"Option 2", 'opt_3'=>"Option 3");
		$actual = $this->_frm->select('name', $opt_array, $selected, $options);

		$actual = str_replace("\n", "", $actual);

		$expected = "<select name='name' id='name' class='tbox select form-control' tabindex='1'><option value='opt_1'>Option 1</option><option value='opt_2' disabled='disabled'>Option 2</option><option value='opt_3' selected='selected'>Option 3</option></select>";

		self::assertEquals($expected,$actual);


		// test group opt-array.

		$opt_array = array(
			'GROUP 1' => array ('opt_1'=>"Option 1", 'opt_2'=>"Option 2", 'opt_3'=>"Option 3"),
			'GROUP 2' => array ('opt_4'=>"Option 4", 'opt_5'=>"Option 5", 'opt_6'=>"Option 6"),
		);

		$actual = $this->_frm->select('name', $opt_array, $selected, $options);
		$expected = "<select name='name' id='name' class='tbox select form-control' tabindex='2'>
<optgroup class='optgroup optgroup-group-1 level-1' label='GROUP 1'>
<option value='opt_1'>Option 1</option>
<option value='opt_2' disabled='disabled'>Option 2</option>
<option value='opt_3' selected='selected'>Option 3</option>
</optgroup>
<optgroup class='optgroup optgroup-group-2 level-1' label='GROUP 2'>
<option value='opt_4'>Option 4</option>
<option value='opt_5'>Option 5</option>
<option value='opt_6'>Option 6</option>
</optgroup>

</select>";

		$actual = str_replace(array("\n", "\r"), "", $actual);
		$expected = str_replace(array("\n", "\r"), "", $expected);

		self::assertSame($expected,$actual);


		// Important - Test backward compatibility with selected value as string/integer combination, plus null default option.

		$selected =  '3';
		$opt_array = array(1=>"Option 1", 2=>"Option 2", 3=>"Option 3");
		$actual = $this->_frm->select('name', $opt_array, $selected,null,true);

		$actual = str_replace("\n", "", $actual);
		$expected = "<select name='name' id='name' class='tbox select form-control' tabindex='3'><option value=''>&nbsp;</option><option value='1'>Option 1</option><option value='2'>Option 2</option><option value='3' selected='selected'>Option 3</option></select>";

		self::assertSame($expected,$actual);


	}

	/** @return void */
	public function testSelectLeavesTheOptionKeyedZeroAloneWhenNothingIsSelected()
	{
		$this->_frm->__construct(true);

		$opt_array = array('' => 'Recommended', 3 => 'Token or same site', 0 => 'Off');

		$actual = $this->_frm->select('csrf_enforce', $opt_array, '');

		self::assertSame(1, substr_count($actual, "selected='selected'"),
			'An empty selection must mark exactly one option selected');
		self::assertSame(1, substr_count($actual, "<option value='' selected='selected'>"),
			'An empty selection must select the empty option, not the one keyed zero');

		$grouped = $this->_frm->select('csrf_enforce', array('GROUP' => $opt_array), '');

		self::assertSame(1, substr_count($grouped, "selected='selected'"),
			'The grouped path must not select the option keyed zero either');

		$stored = $this->_frm->select('csrf_enforce', $opt_array, '0');

		self::assertSame(1, substr_count($stored, "<option value='0' selected='selected'>"),
			'A stored zero still selects the option keyed zero');

		$multiple = $this->_frm->select('csrf_enforce', $opt_array, '', array('multiple' => 1));

		self::assertSame(1, substr_count($multiple, "selected='selected'"),
			'A multiple select must not select the option keyed zero for an empty selection either');

		$userclasses = $this->_frm->uc_select('uc', '');

		self::assertSame(0, preg_match("/<option value='0'[^>]*selected='selected'/", $userclasses),
			'An empty userclass selection must not select Everyone');
	}


	public function testUcSelect()
	{

		// 'nobody,public,main,admin,classes,matchclass,member, no-excludes'; // 255, 0, 250, 254,

		$tests = array(
			0   => array('value' => '', 'default'=>null, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='255' selected"),
			1   => array('value' => 0, 'default'=>null, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='0' selected"),
			2   => array('value' => '0', 'default'=>null, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='0' selected"),
			3   => array('value' => null, 'default'=>null, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='255' selected"),
			4   => array('value' => null, 'default'=>254, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='254' selected"),
			5   => array('value' => '', 'default'=>254, 'options'=>'nobody,public,main,admin,member,no-excludes', 'expected' => "value='254' selected"),
		);

		foreach($tests as $var)
		{
			$result = $this->_frm->uc_select('uc', $var['value'], $var['options'], array('default'=>$var['default']));
			self::assertStringContainsString($var['expected'],$result);
		}

	}

	/**
	 * @return array[] stored value, picker options, several classes or one, the ids selected
	 */
	public static function provideClassesNotOffered()
	{
		return array(
			'read only'                       => array(251, 'public,guest,nobody,member,admin,main,classes', false, array('251')),
			'read only, as text'              => array('251', 'public,member', false, array('251')),
			'a class that is gone'            => array(199, 'public,guest,nobody,member,admin,main,classes', false, array('199')),
			'everybody, where not offered'    => array('0', 'nobody,admin', false, array('0')),
			'an exclusion, where not offered' => array('-254', 'nobody,admin,no-excludes', false, array('-254')),
			'several classes'                 => array('254, 251,199,251', 'member,admin', true, array('254', '251', '199')),
			'offered'                         => array(253, 'public,member', false, array('253')),
			'an offered exclusion'            => array('-254', 'nobody,admin', false, array('-254')),
			'nothing stored'                  => array('', 'member,admin', false, array('253')),
			'an empty list'                   => array(',', 'member,admin', true, array()),
			'nothing, as an array'            => array(array(), 'member,admin', true, array()),
		);
	}

	/**
	 * @dataProvider provideClassesNotOffered
	 */
	public function testUcSelectKeepsAStoredClassTheListDoesNotOffer($stored, $options, $multiple, $selected)
	{
		$html = $this->_frm->uc_select('uc', $stored, $options, array('multiple' => $multiple));

		preg_match_all("/<option value='([^']*)' selected='selected'/", $html, $found);

		self::assertSame($selected, $found[1]);
		self::assertStringEndsWith('</select>', trim($html));
	}

	public function testUc_select_single_numeric()
	{
		$uc_options = 'admin';
		$select_options = array('multiple' => false);
		$opt_options = array();
		$actual = $this->_frm->uc_select('uc', 254, $uc_options, $select_options, $opt_options);
		$expected = "<select name='uc' id='uc' class='tbox select form-control'>\n<option value='254' selected='selected'>&nbsp;&nbsp;Admin</option>\n\n<optgroup label='Everyone but..'>\n<option value='-254'>&nbsp;&nbsp;Not Admin</option>\n</optgroup>\n\n</select>";

		self::assertEquals($expected, $actual);
	}

	public function testUc_select_single_string()
	{
		$uc_options = 'admin';
		$select_options = array('multiple' => false);
		$opt_options = array();
		$actual = $this->_frm->uc_select('uc', 'Admin', $uc_options, $select_options, $opt_options);
		$expected = "<select name='uc' id='uc' class='tbox select form-control'>\n<option value='254' selected='selected'>&nbsp;&nbsp;Admin</option>\n\n<optgroup label='Everyone but..'>\n<option value='-254'>&nbsp;&nbsp;Not Admin</option>\n</optgroup>\n\n</select>";

		self::assertEquals($expected, $actual);
	}

	public function testUc_select_multi_numeric()
	{
		$uc_options = 'member,admin';
		$select_options = array('multiple' => true);
		$opt_options = array();
		$actual = $this->_frm->uc_select('uc', '254,253', $uc_options, $select_options, $opt_options);
		$expected = "<select name='uc[]' id='uc' class='tbox select form-control' multiple='multiple'>\n<option value='254' selected='selected'>&nbsp;&nbsp;Admin</option>\n<option value='253' selected='selected'>&nbsp;&nbsp;Members</option>\n\n<optgroup label='Everyone but..'>\n<option value='-254'>&nbsp;&nbsp;Not Admin</option>\n<option value='-253'>&nbsp;&nbsp;Not Members</option>\n</optgroup>\n\n</select>";

		self::assertEquals($expected, $actual);
	}

	public function testUc_select_multi_string()
	{
		$uc_options = 'member,admin';
		$select_options = array('multiple' => true);
		$opt_options = array();
		$actual = $this->_frm->uc_select('uc', 'Admin,Members', $uc_options, $select_options, $opt_options);
		$expected = "<select name='uc[]' id='uc' class='tbox select form-control' multiple='multiple'>\n<option value='254' selected='selected'>&nbsp;&nbsp;Admin</option>\n<option value='253' selected='selected'>&nbsp;&nbsp;Members</option>\n\n<optgroup label='Everyone but..'>\n<option value='-254'>&nbsp;&nbsp;Not Admin</option>\n<option value='-253'>&nbsp;&nbsp;Not Members</option>\n</optgroup>\n\n</select>";

		self::assertEquals($expected, $actual);
	}

	public function testUc_select_multi_mixed()
	{
		$uc_options = 'member,admin';
		$select_options = array('multiple' => true);
		$opt_options = array();
		$actual = $this->_frm->uc_select('uc', 'Admin,253', $uc_options, $select_options, $opt_options);
		$expected = "<select name='uc[]' id='uc' class='tbox select form-control' multiple='multiple'>\n<option value='254' selected='selected'>&nbsp;&nbsp;Admin</option>\n<option value='253' selected='selected'>&nbsp;&nbsp;Members</option>\n\n<optgroup label='Everyone but..'>\n<option value='-254'>&nbsp;&nbsp;Not Admin</option>\n<option value='-253'>&nbsp;&nbsp;Not Members</option>\n</optgroup>\n\n</select>";

		self::assertEquals($expected, $actual);
	}

	public function testOption()
	{
		$options = array('disabled'=>true);
		$actual = $this->_frm->option('name','value', '', $options);
		$expected = "<option value='value' disabled='disabled'>name</option>";

		self::assertEquals($expected, $actual);

		$tests = ['true'=>'True', 'false'=>'False', 'legacy'=>'Legacy'];

		foreach($tests as $k=>$v)
		{
			$expected = "<option value='$k'>$v</option>";
			$result = $this->_frm->option($v,$k);
			self::assertSame($expected, $result);
		}

		self::assertSame("<option value='1'>".LAN_YES."</option>", $this->_frm->option('LAN_YES', 1));
		self::assertSame("<option value='1'>LAN_YES</option>", $this->_frm->option('LAN_YES', 1, false, array('dataLabels' => true)));
	}

	public function testOption_multi()
	{
		$tests = array(
			0 => array(
				'optArray'   => array ( 2 => 'Category 1', 3 => 'Category 2', 1 => 'Misc', ),
				'value'     => '3',
				'expected'  => "<option value='2'>Category 1</option><option value='3' selected='selected'>Category 2</option><option value='1'>Misc</option>",
			),

			1 => array(
				'optArray'   => array ( 'noindex' => 'NoIndex', 'nofollow' => 'NoFollow', 'noarchive' => 'NoArchive', 'noimageindex' => 'NoImageIndex', ),
				'value'     => array ( 0 => 'noarchive', 1 => 'noimageindex', ),
				'expected'  => "<option value='noindex'>NoIndex</option><option value='nofollow'>NoFollow</option><option value='noarchive' selected='selected'>NoArchive</option><option value='noimageindex' selected='selected'>NoImageIndex</option>",

			),

			2 => array(
				'optArray'   => array ( 'noindex' => 'NoIndex', 'nofollow' => 'NoFollow', 'noarchive' => 'NoArchive', 'noimageindex' => 'NoImageIndex', ),
				'value'     => '',
				'expected'  => "<option value='noindex'>NoIndex</option><option value='nofollow'>NoFollow</option><option value='noarchive'>NoArchive</option><option value='noimageindex'>NoImageIndex</option>",

			),

			3 => array(
				'optArray'   => array ( 'default' => 'Default', 'nav' => 'Nav', ),
				'value'     => 'default',
				'expected'  => "<option value='default' selected='selected'>Default</option><option value='nav'>Nav</option>",

			),

			4 => array(
				'optArray'   => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ),
				'value'     => array ( 0 => '1', 1 => '4', ),
				'expected'  => "<option value='0'>Default Area</option><option value='1' selected='selected'>Default Area - Title</option><option value='4' selected='selected'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option>",
			),

			5 => array(
				'optArray'   => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ),
				'value'     => array ( 0 => ''),
				'expected'  => "<option value='0' selected='selected'>Default Area</option><option value='1'>Default Area - Title</option><option value='4'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option>",
				'options'   => array('empty'=>'0')
			),

			6 => array(
				'optArray'   => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ),
				'value'     => '',
				'expected'  => "<option value='0' selected='selected'>Default Area</option><option value='1'>Default Area - Title</option><option value='4'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option>",
				'options'   => array('empty'=>'0')
			),

			7 => array(
				'optArray'   => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ),
				'value'     => array ( 0 => ''),
				'expected'  => "<option value='0'>Default Area</option><option value='1' selected='selected'>Default Area - Title</option><option value='4'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option>",
				'options'   => array('empty'=>'1')
			),

			8 => array(
				'optArray'   => array ( 0 => 'Default Area', 1 => 'Default Area - Title', 4 => 'Default Area - Title/Summary', 2 => 'Sidebar - Othernews', 3 => 'Sidebar - Othernews 2', 5 => 'Carousel', 6 => 'News Grid Menu', ),
				'value'     => '',
				'expected'  => "<option value='0'>Default Area</option><option value='1' selected='selected'>Default Area - Title</option><option value='4'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option>",
				'options'   => array('empty'=>'1')
			),


		);

		foreach($tests as $index => $row)
		{
			$actual = $this->_frm->option_multi($row['optArray'],$row['value'], varset($row['options'], []));
			$actual = str_replace("\n", '', $actual);
			self::assertSame($row['expected'], $actual, 'Test #'.$index.' failed');
		}

	}
			public function testHidden()
			{
				$result = $this->_frm->hidden('name','on',['id'=>'my-field']);
				self::assertSame("<input type='hidden' name='name' value='on' id='my-field' />", $result);
			}
			public function testButton()
			{
				$tests = array(
					0   => array(
							'name'      => 'form_button',
							'value'     => 'go',
							'action'    => 'button',
							'label'     => '',
							'options'   => array('class' => 'btn-primary custom-class', 'data-my-value' => '1323')
					),
					1   => array(
							'name'      => 'form_update',
							'value'     => '1',
							'action'    => 'update',
							'label'     => '',
							'options'   => array('class' => 'btn-custom', 'data-my-value' => '365')
					),
					2   => array(
							'name'      => 'form_noaction',
							'value'     => 'go',
							'action'    => null,
							'label'     => '',
							'options'   => array( 'data-my-value' => '365')
					),
					3   => array(
							'name'      => 'form_checkall',
							'value'     => 1,
							'action'    => 'checkall',
							'label'     => 'Check All',
							'options'   => array( 'data-my-value' => '365')
					),
					4   => array(
							'name'      => 'form_submit',
							'value'     => 'My Label',
							'action'    => '',
							'label'     => '',
							'options'   => array('loading'=>false)
					),


				);

				$expected = array (
					  0 => "<button data-loading-icon='fa-spinner' type='button' name='form_button' value='go' id='form-button' class='btn btn-primary custom-class' data-my-value='1323'><span>go</span></button>",
					  1 => "<button data-loading-icon='fa-spinner' type='submit' name='form_update' value='1' id='form-update' class='btn update btn-custom btn-success' data-my-value='365'><span>1</span></button>",
					  2 => "<button data-loading-icon='fa-spinner' type='submit' name='form_noaction' value='go' id='form-noaction' class='btn btn-default' data-my-value='365'><span>go</span></button>",
					  3 => "<button data-loading-icon='fa-spinner' type='submit' name='form_checkall' value='1' id='form-checkall' class='btn checkall btn-default btn-mini btn-xs' data-my-value='365'><span>Check All</span></button>",
					  4 => "<button type='submit' name='form_submit' value='My Label' id='form-submit' class='btn btn-default'><span>My Label</span></button>",
				);

			//	$ret = [];
				foreach($tests as $index => $var)
				{
					$result = $this->_frm->button($var['name'], $var['value'], $var['action'], $var['label'], $var['options']);
					self::assertSame($expected[$index],$result, "Mismatch on #".$index);
				//	$ret[] = $result;
				}

			//	var_export($ret);
			}
			public function testAdmin_button()
			{
				$result = $this->_frm->admin_button('update_id', "Update", 'update');
				$expected = "<button data-loading-icon='fa-spinner' type='submit' name='update_id' value='Update' id='update-id' class='btn update btn-success'><span>Update</span></button>";

				self::assertSame($expected, $result);
			}

			/**
			 * A caller that names its own Bootstrap variant must not have the
			 * action's default colour appended on top of it.
			 */
			public function testAdmin_buttonKeepsCallerButtonVariant()
			{
				$expected = array(
					'btn-secondary'         => 'btn update btn-secondary',
					'btn-light'             => 'btn update btn-light',
					'btn-dark'              => 'btn update btn-dark',
					'btn-outline-primary'   => 'btn update btn-outline-primary',
					'btn-outline-danger'    => 'btn update btn-outline-danger',
					'btn-primary'           => 'btn update btn-primary',
					'my-theme-button'       => 'btn update my-theme-button btn-success',
				);

				$actual = array();

				foreach(array_keys($expected) as $class)
				{
					$button = $this->_frm->admin_button('update_id', 'Update', 'update', '', array('class' => $class));
					preg_match("/class='([^']*)'/", $button, $match);
					$actual[$class] = $match[1];
				}

				self::assertSame($expected, $actual);
			}

			/**
			 * The Bootstrap dropdown form of button() builds its markup by
			 * hand. Lock the bare rendering byte-for-byte, and check that a
			 * caller's title, id and data-* reach the toggle anchor while the
			 * dropdown's own wiring keys and non-anchor keys stay off it.
			 */
			public function testButtonDropdown()
			{
				if(!deftrue('BOOTSTRAP'))
				{
					self::markTestSkipped('BOOTSTRAP is not defined; the dropdown form never renders.');
				}

				$items = array('<a href="#">One</a>', '--', '<a href="#">Two</a>');

				$bare = trim(preg_replace('/\s+/', ' ', $this->_frm->button('drop_bare', $items, 'dropdown', 'Menu')));

				self::assertSame('<div class="btn-group pull-left"> '
					.'<a class="btn dropdown-toggle " data-toggle="dropdown" data-bs-toggle="dropdown" href="#"> '
					.'Menu <span class="caret"></span> </a> '
					.'<ul class="dropdown-menu"> '
					.'<li class="dropdown-item"><a href="#">One</a></li>'
					.'<li class="dropdown-item divider"><hr class="dropdown-divider" /></li>'
					.'<li class="dropdown-item"><a href="#">Two</a></li> '
					.'</ul> </div>', $bare);

				$decorated = $this->_frm->button('drop_opts', array('<a href="#">One</a>'), 'dropdown', 'Menu', array(
					'class'          => 'btn-info',
					'align'          => 'right',
					'class_ul'       => 'my-ul',
					'class_li'       => 'my-li',
					'title'          => 'Pick one',
					'id'             => 'my-drop',
					'data-e-test'    => 'yes',
					'data-bs-toggle' => 'tooltip', // collides with the dropdown's own wiring; must not duplicate
					'tabindex'       => 7,         // not an anchor key here; must not appear
				));

				preg_match('/<a ([^>]+)>/', $decorated, $match);
				$anchor = $match[1];

				self::assertStringContainsString('class="btn dropdown-toggle btn-info"', $anchor);
				self::assertStringContainsString("title='Pick one'", $anchor);
				self::assertStringContainsString("id='my-drop'", $anchor);
				self::assertStringContainsString("data-e-test='yes'", $anchor);
				self::assertSame(1, substr_count($anchor, 'data-bs-toggle'));
				self::assertStringNotContainsString('tabindex', $anchor);
				self::assertStringContainsString('pull-right', $decorated);
				self::assertStringContainsString('class="dropdown-menu my-ul"', $decorated);
				self::assertStringContainsString('class="dropdown-item my-li"', $decorated);
			}
			public function testGet_attributes()
			{
				$options = array(
					'class'             => 'myclass',
					'id'                => 'custom-id',
					'readonly'          => true,
					'data-something'    => 'custom-att'
				);

				$actual = $this->_frm->get_attributes($options);
				$expected = " class='myclass' id='custom-id' readonly='readonly' data-something='custom-att'";

				self::assertSame($expected, $actual);
			}

			/**
			 * @link https://github.com/e107inc/e107/issues/4572
			 */
			public function testGet_attributesOther()
			{
				$options = array(
					'size'  => '300px',
					'other' => 'v-bind:class="{ active: isActive }"',
				);

				$actual = $this->_frm->get_attributes($options);
				$expected = ' size=\'300px\' v-bind:class="{ active: isActive }"';

				self::assertSame($expected, $actual);
			}
			public function testName2id()
			{
				$text       = "Something?hello=there and test";
				$expected   = 'something-hello-there-and-test';

				$result = $this->_frm->name2id($text);

				self::assertEquals($expected, $result);

				// Test with diacritics
				$text       = "Façade, Jalapeño, Frappé";
				$expected   = 'facade-jalapeno-frappe';

				$result = $this->_frm->name2id($text);
				self::assertEquals($expected, $result);

			}
	public function testRenderValue()
	{
		date_default_timezone_set('America/Phoenix');

		$frm = $this->_frm;

		$expected = array(
			'text_001' => 'some text',

			'number_001' => 555,
			'number_002' => "<a class='e-tip e-editable editable-click' data-name='number_002' title=\"Edit Number 002\" data-type='text' data-pk='0' data-url='".e_SELF."?mode=&action=inline&id=0&ajax_used=1' href='#'>444</a>",

			'bool_001' => constant('ADMIN_TRUE_ICON'),
			'bool_002' => "<a class='e-tip e-editable editable-click e-editable-boolean' data-name='bool_002' data-source='{\"0\":\"\u0026cross;\",\"1\":\"\u0026check;\"}'   title=\"Edit Bool 002\" data-type='select' data-inputclass='x-editable-bool-002 e-editable-boolean' data-value=\"1\"   href='#'  data-class='e-editable-boolean' data-url='".e_SELF."?mode=&amp;action=inline&amp;id=0&amp;ajax_used=1'>&check;</a>",

			'dropdown_001' => 'Label 2',
			'dropdown_002' => "Option 2",

			'textarea_001' => "the quick brown fox jumps over the lazy dog",

			'layout_001'    => 'default',
			'layout_002'    => 'default',
			'image_001'    => "<a href='".e_HTTP."e107_themes/bootstrap3/images/e107_adminlogo.png' data-modal-caption='e107_adminlogo.png' data-target='#uiModal' class='e-modal e-image-preview' title='e107_adminlogo.png' rel='external'><img class=\"thumbnail e-thumb\" src=\"".e_HTTP."thumb.php?src=e_THEME%2Fbootstrap3%2Fimages%2Fe107_adminlogo.png&amp;w=60&amp;h=0\" alt=\"e107_adminlogo.png\" srcset=\"".e_HTTP."thumb.php?src=e_THEME%2Fbootstrap3%2Fimages%2Fe107_adminlogo.png&amp;w=240&amp;h=0 4x\" width=\"60\"  /></a>",
			'image_002'     => "<a href='".e_HTTP."e107_files/downloadimages/butterfly.jpg' data-modal-caption='butterfly.jpg' data-target='#uiModal' class='e-modal e-image-preview' title='butterfly.jpg' rel='external'><img class=\"thumbnail e-thumb\" src=\"".e_HTTP."e107_files/downloadimages/butterfly.jpg\" alt=\"butterfly.jpg\" width=\"60\"  /></a>",


			'checkboxes_001'       => 'Check Opt 2, Check Opt 3',
			'country_001'       => 'Australia',
			'country_002'       => '',
			'ip_001'            =>  "<span title='::1'>::1</span>",
			'templates_001'     => 'mytemplate',
			'radio_001'         => 'Radio Opt 2',
			'tags_001'          => 'keyword1, keyword2, keyword3',
			'bbarea_001'        => '<!-- bbcode-html-start --><b>bold</b><!-- bbcode-html-end -->',
			'icon_001'          => "<span class='icon-preview'><img class='icon' src='".e_HTTP."e107_images/e107_icon_32.png' alt='e107_icon_32.png'  /></span>",

			'file_001'          => '<a href="'.SITEURL.'e107_media/000000test/files/test.zip" title="Direct link to {e_MEDIA_FILE}test.zip" rel="external">{e_MEDIA_FILE}test.zip</a>',
			'files_001'         => '<ol><li>{e_MEDIA_FILE}test.zip</li></ol>',
			'datestamp_001'     => '03 Nov 2023 : 14:47',
			'date_001'          => '2018-08-23',
			'userclass_001'     => 'Everyone (public)',
			'userclasses_001'   => 'Everyone (public)<br />PRIVATEMENU',
			'user_001'          => \Helper\AdminLogin::ADMIN_USER,
			'url_001'           => "<a href='https://e107.org' title='https://e107.org'>https://e107.org</a>",
			'email_001'         => "<a href='mailto:me@email.com' title='me@email.com'>me@email.com</a>",
			'hidden_001'        => '',
			//	'method_001'        => 'custom-value',
			'language_001'      => 'French',
			'userclass_002'     => 'Everyone (public)',
			'media_001'         => '',
			'dropdown_003'      => '',
			'dropdown_004'      => '',
			//	'lanlist_001'       => 'German', // only works with multiple languages installed.


		);

//Check Opt 2, Check Opt 3

		foreach($this->_fields as $field=>$att)
		{
			$value = $this->_values[$field];
			$result  = $frm->renderValue($field, $value, $att);

			/*	echo "-- ".$field."-- \n";
				print_r($result);
				echo "\n\n";*/

			if(!isset($expected[$field]))
			{
				$this->expectExceptionMessage('\$expected value for '.$field.' not set in script');
				$this->expectExceptionMessage($result);
			}

			self::assertEquals($expected[$field], $result, 'Mismatch on '.$field);
		}


	}

	public function testAListCellReadsAStoredTextAsAWhole()
	{
		$text = array('type' => 'text', 'title' => 'Title');
		$tests = array(
			'a comment in an address'  => array('A <a href=&quot;#<!--&quot;><i onload=bad()>-->&quot;>y</a>', 'A <a href="#&lt;!--"><i>--&gt;"&gt;y</i></a>'),
			'a comment in a title'     => array('A <b title=&quot;<!-- it&#039;s &amp;quot;x&amp;quot; -->&quot;>y</b>', 'A <b title="&lt;!-- it\'s &#x22;x&#x22; --&gt;">y</b>'),
			'a frame'                  => array('A <iframe src=&quot;/x&quot;><b title=&quot;t&quot;>y</b></iframe> B', 'A  B'),
			'a script'                 => array('A <script>var a = 1;</script> B', 'A  B'),
			'a style'                  => array('A <style type=&quot;text/css&quot;>.a { color: red }</style> B', 'A  B'),
			'a textarea'               => array('A <textarea><b>c</b></textarea> B', 'A  B'),
			'a comment, a line, signs' => array("<!-- c -->A &quot;q&quot; &gt; &amp;\n<b title=&quot;t&quot;>{SITENAME} [b]y[/b]</b>", "<!-- c -->A &quot;q&quot; &gt; &amp;\n<b title=\"t\">{SITENAME} [b]y[/b]</b>"),
		);

		foreach($tests as $name => $test)
		{
			self::assertSame($test[1], $this->_frm->renderValue('page_title', $test[0], $text, 5), $name);
		}
	}

	/**
	 * @return array[] a stored text, and what the cell holds
	 */
	public function cellsWithATagInCapitals()
	{
		return array(
			'a break and an i' => array('a<BR title=&quot;b&quot; /><I title=&quot;c&quot;>d</I>', 'title="c"'),
			'an iframe'        => array('A <IFRAME src=&quot;/x&quot;><b title=&quot;t&quot;>y</b></IFRAME> B', 'A  B'),
		);
	}

	/**
	 * @dataProvider cellsWithATagInCapitals
	 * @param string $stored
	 * @param string $shown
	 */
	public function testAListCellShowsATagInCapitalsTheSameWhateverTheLocale($stored, $shown)
	{
		$text = array('type' => 'text', 'title' => 'Title');
		$expected = $this->_frm->renderValue('page_title', $stored, $text, 5);
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$cell = $this->_frm->renderValue('page_title', $stored, $text, 5);
		}
		finally
		{
			$restore();
		}

		self::assertStringContainsString($shown, $expected);
		self::assertSame($expected, $cell);
	}

	/**
	 * A list cell prints an HTML author's stored text with each attribute value quoted.
	 */
	public function testAListCellPrintsStoredHtmlQuoted()
	{
		$stored = 'Title <b title=&quot;x autofocus onfocus=alert(1) y&quot;>T</b>';

		foreach(array('text' => array(), 'inline' => array('editable' => 1), 'tags' => array()) as $case => $readParms)
		{
			$attributes = array('type' => ($case === 'tags') ? 'tags' : 'text', 'title' => 'Title', 'readParms' => $readParms);
			$b = $this->parsedCell($this->_frm->renderValue('page_title', $stored, $attributes, 5))->getElementsByTagName('b')->item(0);

			self::assertNotNull($b, $case);
			self::assertSame(1, $b->attributes->length, $case);
			self::assertSame('x autofocus onfocus=alert(1) y', $b->getAttribute('title'), $case);
		}

		$cells = array(
			'textarea inline' => array('type' => 'textarea', 'title' => 'Tooltip', 'readParms' => array('editable' => 1)),
			'url'             => array('type' => 'url', 'title' => 'URL'),
			'email'           => array('type' => 'email', 'title' => 'Email'),
		);
		foreach($cells as $case => $attributes)
		{
			$doc = $this->parsedCell($this->_frm->renderValue('lw_tooltip', 'https://example.com/ '.$stored, $attributes, 5));
			self::assertSame(0, (new DOMXPath($doc))->query('//*[@onfocus]')->length, $case);
		}

		$html = '<span title="a &quot; tabindex=1 autofocus onfocus=x() b">S</span>';
		$labels = array(
			'option'         => $this->_frm->option($html, 'v'),
			'dropdown label' => $this->_frm->renderValue('page_chapter', 2, array('type' => 'dropdown', 'title' => 'Chapter', 'writeParms' => array('optArray' => array(2 => $html))), 5),
		);
		$joined = array(
			'option after a quote'   => $this->_frm->option("Ajouter l' ".$stored, 'v'),
			'quoted wrapper'         => $this->_frm->renderValue('page_chapter', 2, array('type' => 'dropdown', 'title' => 'Chapter', 'writeParms' => array('optArray' => array(2 => "<span class='badge'>".$stored.'</span>'))), 5),
			'json text'              => $this->_frm->renderValue('page_title', json_encode(array($stored)), array('type' => 'text', 'title' => 'Title'), 5),
			'raw < in a stored url'  => $this->_frm->renderValue('page_title', 'Title <a href=&quot;x<&quot; title=&quot;y autofocus onfocus=x() z&quot;>T</a>', array('type' => 'text', 'title' => 'Title'), 5),
			'raw > in a stored url'  => $this->_frm->option('Title <a href=&quot;x>&quot;>A</a><b title=&quot;y autofocus onfocus=x() z&quot;>T</b>', 'v'),
		);
		foreach($joined as $case => $cell)
		{
			self::assertSame(0, (new DOMXPath($this->parsedCell($cell)))->query('//*[@onfocus]')->length, $case);
		}

		$long = $this->_frm->renderValue('page_title', '<b title=&quot;'.str_repeat('x', 30000).' autofocus onfocus=x() y&quot;>L</b>', array('type' => 'text', 'title' => 'Title'), 5);
		self::assertStringContainsString('<b title="'.str_repeat('x', 30000).' autofocus onfocus=x() y">L</b>', $long, 'long attribute value');

		$jit = ini_get('pcre.jit');
		$limit = ini_get('pcre.backtrack_limit');
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1');
		try
		{
			$failed = $this->_frm->renderValue('page_title', $stored, array('type' => 'text', 'title' => 'Title'), 5);
		}
		finally
		{
			ini_set('pcre.backtrack_limit', $limit);
			if ($jit !== false)
			{
				ini_set('pcre.jit', $jit);
			}
		}
		self::assertSame(0, (new DOMXPath($this->parsedCell($failed)))->query('//*[@onfocus]')->length, 'pattern failure');
		self::assertStringContainsString('&lt;b title=', $failed, 'pattern failure prints text');

		foreach($labels as $case => $label)
		{
			$span = $this->parsedCell($label)->getElementsByTagName('span')->item(0);
			self::assertSame(1, $span->attributes->length, $case);
			self::assertSame('a " tabindex=1 autofocus onfocus=x() b', $span->getAttribute('title'), $case);
		}

		$preview = $this->_frm->renderValue('lw_tooltip', 'Tip <b title=&quot;'.str_repeat('a', 60).' b&quot;>X</b>', $cells['textarea inline'], 5);
		self::assertSame(0, $this->parsedCell($preview)->getElementsByTagName('b')->length, 'textarea preview cut');

		$restoreClasses = $this->withUserClasses(array(array('userclass_id' => 77, 'userclass_name' => $stored, 'userclass_description' => '', 'userclass_accum' => '77', 'userclass_perms' => '')));

		try
		{
			$classCells = array(
				'userclass'   => $this->_frm->renderValue('page_class', 77, array('type' => 'userclass', 'title' => 'Visibility'), 5),
				'userclasses' => $this->_frm->renderValue('page_class', '77', array('type' => 'userclasses', 'title' => 'Visibility'), 5),
			);
		}
		finally
		{
			$restoreClasses();
		}

		foreach($classCells as $case => $html)
		{
			self::assertStringContainsString('>T</b>', $html, $case);
			self::assertSame(0, (new DOMXPath($this->parsedCell($html)))->query('//*[@onfocus]')->length, $case);
		}

		$label = $this->_frm->renderValue('page_chapter', 2, array('type' => 'dropdown', 'title' => 'Chapter', 'writeParms' => array('optArray' => array(2 => $stored)), 'readParms' => array('editable' => 1)), 5);
		self::assertStringContainsString('<b title="x autofocus onfocus=alert(1) y">T</b>', $label, 'dropdown label');

		$shortened = $this->_frm->renderValue('page_title', '<b title=&quot;a&gt;b&quot;>autofocus tabindex=1 onfocus=x() </b>'.str_repeat('z', 80), array('type' => 'text', 'title' => 'Title', 'readParms' => array('htmltruncate' => 50)), 5);
		self::assertStringContainsString('<b title="a&gt;b">autofocus', $shortened, 'htmltruncate');

		$inline = $this->_frm->renderValue('page_title', 'How onerror works', array('type' => 'text', 'title' => 'Title', 'readParms' => array('editable' => 1)), 5);
		self::assertStringContainsString("data-value='How onerror works'", $inline, 'inline editor value');
	}

	/**
	 * A user column's modal caption, which the admin script sets as text, reads as the name the link shows.
	 */
	public function testAUserLinkCaptionReadsAsTheNameItShows()
	{
		foreach(array("O'Brien", 'Tom & "Jerry"') as $typed)
		{
			$readParms = array('link' => 1, '__nameval' => e107::getParser()->toDB($typed));
			$link = $this->parsedCell($this->_frm->renderValue('user_id', 5, array('type' => 'user', 'title' => 'User', 'readParms' => $readParms), 1))->getElementsByTagName('a')->item(0);

			self::assertSame($typed, $link->textContent);
			self::assertSame('User #5 : '.$typed, $link->getAttribute('data-modal-caption'));
		}
	}

	/**
	 * A user column prints a name stored with markup as text, linked, plain and inline-editable.
	 */
	public function testAUserColumnPrintsAStoredNameAsText()
	{
		$stored = self::storedName();
		$cells = array(
			'link'     => array('link' => 1, '__nameval' => $stored),
			'plain'    => array('__nameval' => $stored),
			'editable' => array('editable' => 1, '__nameval' => $stored),
		);

		foreach($cells as $kind => $readParms)
		{
			$doc = $this->parsedCell($this->_frm->renderValue('user_id', 5, array('type' => 'user', 'title' => 'User', 'readParms' => $readParms), 1));

			self::assertSame(0, $doc->getElementsByTagName('name-x')->length, $kind);
			self::assertStringContainsString($stored, $doc->getElementsByTagName('body')->item(0)->textContent, $kind);
		}
	}

	/**
	 * @param string $html
	 * @return DOMDocument $html parsed as the body of a page
	 */
	private function parsedCell($html)
	{
		$doc = new DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$doc->loadHTML('<!DOCTYPE html><html><body>'.$html.'</body></html>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		return $doc;
	}

	/**
	 * @return array[] a value, the field that lists it as a picture, and how many pictures the field's referrer policy goes on
	 */
	public function listedPictures()
	{
		$thumbnail = array('type' => 'image', 'readParms' => array('thumb' => 1, 'w' => 375, 'h' => 211, 'link' => false, 'fallback' => '{e_IMAGE}admin_images/nopreview.png'));

		return array(
			'a remote image'     => array('https://e107.org/e107tests/preview.jpg', $thumbnail, 1),
			'the fallback image' => array('', $thumbnail, 0),
			'a remote icon'      => array('https://e107.org/e107tests/icon_32.png', array('type' => 'icon', 'readParms' => array()), 1),
		);
	}

	/**
	 * @dataProvider listedPictures
	 * @param string $value
	 * @param array $field
	 * @param int $pictures
	 */
	public function testRenderValueGivesTheValuesPictureTheReferrerPolicyOfItsReadParmsAndChangesNothingElse($value, array $field, $pictures)
	{
		$base = $this->_frm->renderValue('n2q7c_picture', $value, $field);
		$field['readParms']['referrerpolicy'] = 'no-referrer';

		self::assertStringContainsString('<img ', $base);
		self::assertOnlyTheReferrerPolicyWasAdded($pictures, $base, $this->_frm->renderValue('n2q7c_picture', $value, $field));
	}

	public function testRenderValueInline()
	{
		foreach($this->_fields as $field=>$att)
		{
			if(isset($this->_fields[$field]['inline']))
			{
				continue;
			}

			$this->_fields[$field]['inline'] = true;
		}

		foreach($this->_fields as $field=>$att)
		{
			if($att['inline'] !== true)
			{
				continue;
			}

			$value = $this->_values[$field];
			$result  = $this->_frm->renderValue($field, $value, $att, 23);

			if(!isset($this->_values[$field]))
			{
				$this->expectExceptionMessage('\$expected value for \$field not set in script');
				//	$this->expectExceptionMessage($result);
			}

			self::assertStringContainsString('data-token',$result,$field." doesn't contain 'data-token'");
		}

	}

	public function testRenderElement()
	{
		$frm = $this->_frm;
		$frm->__construct(true);

		date_default_timezone_set('America/Phoenix');

		$expected = array(
			'text_001' => "<input type='text' name='text_001' value='some text' maxlength='255'  id='text-001' class='tbox form-control input-xlarge' tabindex='1' />",

			'number_001' => "<input type='number' name='number_001' value='555' min='0' step='1'  id='number-001' class='tbox number e-spinner  input-small form-control' tabindex='2' pattern='^[0-9]*' />",
			'number_002' => "<input type='number' name='number_002' value='444' min='0' step='1'  id='number-002' class='tbox number e-spinner  input-small form-control' tabindex='3' pattern='^[0-9]*' />",

			'bool_001' => "<label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='bool_001' value='1' checked='checked' /> <span>On</span></label> 	<label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='bool_001' value='0' /> <span>Off</span></label>",
			'bool_002' => "<label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='bool_002' value='1' checked='checked' /> <span>On</span></label> 	<label class='radio-inline'><input type='radio' name='bool_002' value='0' /> <span>Off</span></label>",


			'dropdown_001' => "<select name='dropdown_001' id='dropdown-001' class='tbox select form-control' tabindex='3'><option value='opt_value_1'>Label 1</option><option value='opt_value_2' selected='selected'>Label 2</option></select>",
			'dropdown_002' => "<select name='dropdown_002' id='dropdown-002' class='tbox select form-control' tabindex='4'><option value='0'>Option 0</option><option value='1'>Option 1</option><option value='2' selected='selected'>Option 2</option></select>",


			'textarea_001' => "<textarea name='textarea_001' rows='5' cols='40' id='textarea-001' class='form-control input-xlarge' tabindex='5'>the quick brown fox jumps over the lazy dog</textarea>",

			'layout_001'    => "<select name='layout_001' id='news_view' class='tbox select form-control' tabindex='6'><option value='default' selected='selected'>Default</option><option value='videos'>Videos (experimental)</option><option value='nav'>Nav</option></select>",
			'layout_002'    => "<select name='layout_002' id='news_view' class='tbox select form-control' tabindex='7'><option value='default' selected='selected'>Default</option><option value='videos'>Videos (experimental)</option><option value='nav'>Nav</option></select>",

			'image_001'     => "<a href='".e_HTTP."e107_themes/bootstrap3/images/e107_adminlogo.png' data-modal-caption='e107_adminlogo.png' data-target='#uiModal' class='e-modal e-image-preview' title='e107_adminlogo.png' rel='external'><img class=\"thumbnail e-thumb\" src=\"".e_HTTP."thumb.php?src=e_THEME%2Fbootstrap3%2Fimages%2Fe107_adminlogo.png&amp;w=60&amp;h=0\" alt=\"e107_adminlogo.png\" srcset=\"".e_HTTP."thumb.php?src=e_THEME%2Fbootstrap3%2Fimages%2Fe107_adminlogo.png&amp;w=240&amp;h=0 4x\" width=\"60\"  /></a><input type='hidden' name='image_001' value='{e_THEME}bootstrap3/images/e107_adminlogo.png' id='image-001-e-THEME-bootstrap3-images-e107-adminlogo-png' />",
			'image_002'     => "<a href='".e_HTTP."e107_files/downloadimages/butterfly.jpg' data-modal-caption='butterfly.jpg' data-target='#uiModal' class='e-modal e-image-preview' title='butterfly.jpg' rel='external'><img class=\"thumbnail e-thumb\" src=\"".e_HTTP."e107_files/downloadimages/butterfly.jpg\" alt=\"butterfly.jpg\" width=\"60\"  /></a><input type='hidden' name='image_002' value='butterfly.jpg' id='image-002-butterfly-jpg' />",

			'checkboxes_001'       => "<div id='checkboxes-001-container' class='checkboxes checkbox' style='display:inline-block'><label class='checkbox form-check'><input type='checkbox' name='checkboxes_001[1]' value='1' id='checkboxes-001-1-1' class='form-check-input' checked='checked' tabindex='8' /><span>Check Opt 1</span></label><label class='checkbox form-check'><input type='checkbox' name='checkboxes_001[2]' value='1' id='checkboxes-001-2-1' class='form-check-input' tabindex='9' /><span>Check Opt 2</span></label><label class='checkbox form-check'><input type='checkbox' name='checkboxes_001[3]' value='1' id='checkboxes-001-3-1' class='form-check-input' tabindex='10' /><span>Check Opt 3</span></label><label class='checkbox form-check'><input type='checkbox' name='checkboxes_001[4]' value='1' id='checkboxes-001-4-1' class='form-check-input' tabindex='11' /><span><img src=\"images/foo.jpg\" /></span></label></div>",
	//		'country_001'       => "<select name='country_001' id='country-001' class='tbox select form-control' tabindex='12'><option value=''> </option><option value='af'>Afghanistan</option><option value='al'>Albania</option><option value='dz'>Algeria</option><option value='as'>American Samoa</option><option value='ad'>Andorra</option><option value='ao'>Angola</option><option value='ai'>Anguilla</option><option value='aq'>Antarctica</option><option value='ag'>Antigua and Barbuda</option><option value='ar'>Argentina</option><option value='am'>Armenia</option><option value='aw'>Aruba</option><option value='au' selected='selected'>Australia</option><option value='at'>Austria</option><option value='az'>Azerbaijan</option><option value='bs'>Bahamas</option><option value='bh'>Bahrain</option><option value='bd'>Bangladesh</option><option value='bb'>Barbados</option><option value='by'>Belarus</option><option value='be'>Belgium</option><option value='bz'>Belize</option><option value='bj'>Benin</option><option value='bm'>Bermuda</option><option value='bt'>Bhutan</option><option value='bo'>Bolivia</option><option value='ba'>Bosnia-Herzegovina</option><option value='bw'>Botswana</option><option value='bv'>Bouvet Island</option><option value='br'>Brazil</option><option value='io'>British Indian Ocean Territory</option><option value='bn'>Brunei Darussalam</option><option value='bg'>Bulgaria</option><option value='bf'>Burkina Faso</option><option value='bi'>Burundi</option><option value='kh'>Cambodia</option><option value='cm'>Cameroon</option><option value='ca'>Canada</option><option value='cv'>Cape Verde</option><option value='ky'>Cayman Islands</option><option value='cf'>Central African Republic</option><option value='td'>Chad</option><option value='cl'>Chile</option><option value='cn'>China</option><option value='cx'>Christmas Island</option><option value='cc'>Cocos (Keeling) Islands</option><option value='co'>Colombia</option><option value='km'>Comoros</option><option value='cg'>Congo</option><option value='cd'>Congo (Dem.Rep)</option><option value='ck'>Cook Islands</option><option value='cr'>Costa Rica</option><option value='hr'>Croatia</option><option value='cu'>Cuba</option><option value='cy'>Cyprus</option><option value='cz'>Czech Republic</option><option value='dk'>Denmark</option><option value='dj'>Djibouti</option><option value='dm'>Dominica</option><option value='do'>Dominican Republic</option><option value='tp'>East Timor</option><option value='ec'>Ecuador</option><option value='eg'>Egypt</option><option value='sv'>El Salvador</option><option value='gq'>Equatorial Guinea</option><option value='er'>Eritrea</option><option value='ee'>Estonia</option><option value='et'>Ethiopia</option><option value='fk'>Falkland Islands</option><option value='fo'>Faroe Islands</option><option value='fj'>Fiji</option><option value='fi'>Finland</option><option value='fr'>France</option><option value='gf'>French Guyana</option><option value='tf'>French Southern Territories</option><option value='ga'>Gabon</option><option value='gm'>Gambia</option><option value='ge'>Georgia</option><option value='de'>Germany</option><option value='gh'>Ghana</option><option value='gi'>Gibraltar</option><option value='gr'>Greece</option><option value='gl'>Greenland</option><option value='gd'>Grenada</option><option value='gp'>Guadeloupe (French)</option><option value='gu'>Guam (USA)</option><option value='gt'>Guatemala</option><option value='gn'>Guinea</option><option value='gw'>Guinea Bissau</option><option value='gy'>Guyana</option><option value='ht'>Haiti</option><option value='hm'>Heard and McDonald Islands</option><option value='hn'>Honduras</option><option value='hk'>Hong Kong</option><option value='hu'>Hungary</option><option value='is'>Iceland</option><option value='in'>India</option><option value='id'>Indonesia</option><option value='ir'>Iran</option><option value='iq'>Iraq</option><option value='ie'>Ireland</option><option value='il'>Israel</option><option value='it'>Italy</option><option value='ci'>Ivory Coast (Cote D'Ivoire)</option><option value='jm'>Jamaica</option><option value='jp'>Japan</option><option value='jo'>Jordan</option><option value='kz'>Kazakhstan</option><option value='ke'>Kenya</option><option value='ki'>Kiribati</option><option value='kp'>Korea (North)</option><option value='kr'>Korea (South)</option><option value='kw'>Kuwait</option><option value='kg'>Kyrgyzstan</option><option value='la'>Laos</option><option value='lv'>Latvia</option><option value='lb'>Lebanon</option><option value='ls'>Lesotho</option><option value='lr'>Liberia</option><option value='ly'>Libya</option><option value='li'>Liechtenstein</option><option value='lt'>Lithuania</option><option value='lu'>Luxembourg</option><option value='mo'>Macau</option><option value='mk'>Macedonia</option><option value='mg'>Madagascar</option><option value='mw'>Malawi</option><option value='my'>Malaysia</option><option value='mv'>Maldives</option><option value='ml'>Mali</option><option value='mt'>Malta</option><option value='mh'>Marshall Islands</option><option value='mq'>Martinique (French)</option><option value='mr'>Mauritania</option><option value='mu'>Mauritius</option><option value='yt'>Mayotte</option><option value='mx'>Mexico</option><option value='fm'>Micronesia</option><option value='md'>Moldavia</option><option value='mc'>Monaco</option><option value='mn'>Mongolia</option><option value='me'>Montenegro</option><option value='ms'>Montserrat</option><option value='ma'>Morocco</option><option value='mz'>Mozambique</option><option value='mm'>Myanmar</option><option value='na'>Namibia</option><option value='nr'>Nauru</option><option value='np'>Nepal</option><option value='nl'>Netherlands</option><option value='an'>Netherlands Antilles</option><option value='nc'>New Caledonia (French)</option><option value='nz'>New Zealand</option><option value='ni'>Nicaragua</option><option value='ne'>Niger</option><option value='ng'>Nigeria</option><option value='nu'>Niue</option><option value='nf'>Norfolk Island</option><option value='mp'>Northern Mariana Islands</option><option value='no'>Norway</option><option value='om'>Oman</option><option value='pk'>Pakistan</option><option value='pw'>Palau</option><option value='pa'>Panama</option><option value='pg'>Papua New Guinea</option><option value='py'>Paraguay</option><option value='pe'>Peru</option><option value='ph'>Philippines</option><option value='pn'>Pitcairn Island</option><option value='pl'>Poland</option><option value='pf'>Polynesia (French)</option><option value='pt'>Portugal</option><option value='pr'>Puerto Rico</option><option value='ps'>Palestine</option><option value='qa'>Qatar</option><option value='re'>Reunion (French)</option><option value='ro'>Romania</option><option value='ru'>Russia</option><option value='rw'>Rwanda</option><option value='gs'>S. Georgia &amp; S. Sandwich Isls.</option><option value='sh'>Saint Helena</option><option value='kn'>Saint Kitts &amp; Nevis</option><option value='lc'>Saint Lucia</option><option value='pm'>Saint Pierre and Miquelon</option><option value='st'>Saint Tome (Sao Tome) and Principe</option><option value='vc'>Saint Vincent &amp; Grenadines</option><option value='ws'>Samoa</option><option value='sm'>San Marino</option><option value='sa'>Saudi Arabia</option><option value='sn'>Senegal</option><option value='rs'>Serbia</option><option value='sc'>Seychelles</option><option value='sl'>Sierra Leone</option><option value='sg'>Singapore</option><option value='sk'>Slovak Republic</option><option value='si'>Slovenia</option><option value='sb'>Solomon Islands</option><option value='so'>Somalia</option><option value='za'>South Africa</option><option value='es'>Spain</option><option value='lk'>Sri Lanka</option><option value='sd'>Sudan</option><option value='sr'>Suriname</option><option value='sj'>Svalbard and Jan Mayen Islands</option><option value='sz'>Swaziland</option><option value='se'>Sweden</option><option value='ch'>Switzerland</option><option value='sy'>Syria</option><option value='tj'>Tadjikistan</option><option value='tw'>Taiwan</option><option value='tz'>Tanzania</option><option value='th'>Thailand</option><option value='ti'>Tibet</option><option value='tg'>Togo</option><option value='tk'>Tokelau</option><option value='to'>Tonga</option><option value='tt'>Trinidad and Tobago</option><option value='tn'>Tunisia</option><option value='tr'>Turkey</option><option value='tm'>Turkmenistan</option><option value='tc'>Turks and Caicos Islands</option><option value='tv'>Tuvalu</option><option value='ug'>Uganda</option><option value='ua'>Ukraine</option><option value='ae'>United Arab Emirates</option><option value='gb'>United Kingdom</option><option value='us'>United States</option><option value='uy'>Uruguay</option><option value='um'>US Minor Outlying Islands</option><option value='uz'>Uzbekistan</option><option value='vu'>Vanuatu</option><option value='va'>Vatican City State</option><option value='ve'>Venezuela</option><option value='vn'>Vietnam</option><option value='vg'>Virgin Islands (British)</option><option value='vi'>Virgin Islands (USA)</option><option value='wf'>Wallis and Futuna Islands</option><option value='eh'>Western Sahara</option><option value='ye'>Yemen</option><option value='zm'>Zambia</option><option value='zw'>Zimbabwe</option></select>",
			'ip_001'            =>  "<input type='text' name='ip_001' value='::1' maxlength='45'  id='ip-001' class='tbox form-control' tabindex='14' />",
			'templates_001'     => "<select name='templates_001' id='templates-001' class='tbox select form-control' tabindex='15'><option value='bbcode'>Bbcode</option><option value='forum_icons'>Forum Icons</option><option value='forum_poll'>Forum Poll</option><option value='forum_post'>Forum Post</option><option value='forum_posted'>Forum Posted</option><option value='forum_preview'>Forum Preview</option><option value='forum_stats'>Forum Stats</option><option value='forum'>Forum</option><option value='forum_viewforum'>Forum Viewforum</option><option value='forum_viewtopic'>Forum Viewtopic</option><option value='newforumposts_menu'>Newforumposts Menu</option></select>",
			'radio_001'         => "<label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='radio_001' value='1' /> <span>Radio Opt 1</span></label> <label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='radio_001' value='2' checked='checked' /> <span>Radio Opt 2</span></label> <label class='radio-inline form-check-inline'><input class='form-check-input' type='radio' name='radio_001' value='3' /> <span>Radio Opt 3</span></label>",

			//todo check tags_001 is correct.
			'tags_001'          => "<input type='text' name='tags_001' value='keyword1,keyword2,keyword3' maxlength='255'  id='tags-001' tabindex='16' />",

			//	'bbarea_001'        => '<!-- bbcode-html-start --><b>bold</b><!-- bbcode-html-end -->',
			//		'icon_001'          => "<span class='icon-preview'><img class='icon' src='".e_HTTP."e107_images/e107_icon_32.png' alt='e107_icon_32.png'  /></span>",

			'file_001'          => "<input type='hidden' name='file_001' id='file-001' value='{e_MEDIA_FILE}test.zip' style='width:400px' /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=file-001&amp;iframe=1'><span id='file-001_prev' class='btn btn-default btn-secondary btn-small'>{e_MEDIA_FILE}test.zip</span></a>",
			'files_001'         => "<ol><li><input type='hidden' name='files_001[0][path]' id='files-001-0-path' value='{e_MEDIA_FILE}test.zip'  /><input type='hidden' name='files_001[0][name]' id='files-001-0-name' value='test.zip'  /><input type='hidden' name='files_001[0][id]' id='files-001-0-id' value='171'  /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=files-001-0&amp;iframe=1'><span id='files-001-0_prev' class='btn btn-default btn-secondary btn-small'>{e_MEDIA_FILE}test.zip</span></a></li><li><input type='hidden' name='files_001[1][path]' id='files-001-1-path' value=''  /><input type='hidden' name='files_001[1][name]' id='files-001-1-name' value=''  /><input type='hidden' name='files_001[1][id]' id='files-001-1-id' value=''  /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=files-001-1&amp;iframe=1'><span id='files-001-1_prev' class='btn btn-default btn-secondary btn-small'>Choose a file</span></a></li><li><input type='hidden' name='files_001[2][path]' id='files-001-2-path' value=''  /><input type='hidden' name='files_001[2][name]' id='files-001-2-name' value=''  /><input type='hidden' name='files_001[2][id]' id='files-001-2-id' value=''  /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=files-001-2&amp;iframe=1'><span id='files-001-2_prev' class='btn btn-default btn-secondary btn-small'>Choose a file</span></a></li><li><input type='hidden' name='files_001[3][path]' id='files-001-3-path' value=''  /><input type='hidden' name='files_001[3][name]' id='files-001-3-name' value=''  /><input type='hidden' name='files_001[3][id]' id='files-001-3-id' value=''  /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=files-001-3&amp;iframe=1'><span id='files-001-3_prev' class='btn btn-default btn-secondary btn-small'>Choose a file</span></a></li><li><input type='hidden' name='files_001[4][path]' id='files-001-4-path' value=''  /><input type='hidden' name='files_001[4][name]' id='files-001-4-name' value=''  /><input type='hidden' name='files_001[4][id]' id='files-001-4-id' value=''  /><a title='Media Manager : _common_file' class='e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common_file&amp;tagid=files-001-4&amp;iframe=1'><span id='files-001-4_prev' class='btn btn-default btn-secondary btn-small'>Choose a file</span></a></li></ol>",
			'datestamp_001'     => "<input class='tbox e-date input-xlarge form-control' type='text' size='40' id='e-datepicker-datestamp-001' value='Friday, 03 Nov, 2023' data-date-unix ='true' data-date-format='DD, dd M, yyyy' data-date-ampm='false' data-date-language='en' data-date-firstday='0'     /><input type='hidden' name='datestamp_001' id='datestamp-001' value='1699048024' />",
			'date_001'          => "<input class='tbox e-date input-xlarge form-control' type='text' size='40' id='e-datepicker-date-001' value='Thursday, 23 Aug, 2018' data-date-unix ='true' data-date-format='DD, dd M, yyyy' data-date-ampm='false' data-date-language='en' data-date-firstday='0'     /><input type='hidden' name='date_001' id='date-001' value='1535007600' />",
			'userclass_001'     => "<select name='userclass_001' id='userclass-001' class='tbox select form-control' tabindex='18'><option value='0' selected='selected'>Everyone (public)</option><option value='254'>&nbsp;&nbsp;Admin</option><option value='249'>&nbsp;&nbsp;Admins and Mods</option><option value='2'>&nbsp;&nbsp;CONTACT PEOPLE</option><option value='248'>&nbsp;&nbsp;Forum Moderators</option><option value='252'>&nbsp;&nbsp;Guests</option><option value='250'>&nbsp;&nbsp;Main Admin</option><option value='253'>&nbsp;&nbsp;Members</option><option value='1'>&nbsp;&nbsp;PRIVATEMENU</option><option value='255'>No One (inactive)</option><option value='3'>&nbsp;&nbsp;NEWSLETTER</option><optgroup label='Everyone but..'><option value='-254'>&nbsp;&nbsp;Not Admin</option><option value='-249'>&nbsp;&nbsp;Not Admins and Mods</option><option value='-2'>&nbsp;&nbsp;Not CONTACT PEOPLE</option><option value='-248'>&nbsp;&nbsp;Not Forum Moderators</option><option value='-252'>&nbsp;&nbsp;Not Guests</option><option value='-250'>&nbsp;&nbsp;Not Main Admin</option><option value='-253'>&nbsp;&nbsp;Not Members</option><option value='-1'>&nbsp;&nbsp;Not PRIVATEMENU</option><option value='-3'>&nbsp;&nbsp;Not NEWSLETTER</option></optgroup></select>",
			'userclasses_001'   => "<select name='userclasses_001[]' id='userclasses-001' class='tbox select form-control' tabindex='19' multiple='multiple'><option value='0'>Everyone (public)</option><option value='254'>&nbsp;&nbsp;Admin</option><option value='249'>&nbsp;&nbsp;Admins and Mods</option><option value='2'>&nbsp;&nbsp;CONTACT PEOPLE</option><option value='248'>&nbsp;&nbsp;Forum Moderators</option><option value='252'>&nbsp;&nbsp;Guests</option><option value='250'>&nbsp;&nbsp;Main Admin</option><option value='253'>&nbsp;&nbsp;Members</option><option value='1' selected='selected'>&nbsp;&nbsp;PRIVATEMENU</option><option value='255'>No One (inactive)</option><option value='3'>&nbsp;&nbsp;NEWSLETTER</option><optgroup label='Everyone but..'><option value='-254'>&nbsp;&nbsp;Not Admin</option><option value='-249'>&nbsp;&nbsp;Not Admins and Mods</option><option value='-2'>&nbsp;&nbsp;Not CONTACT PEOPLE</option><option value='-248'>&nbsp;&nbsp;Not Forum Moderators</option><option value='-252'>&nbsp;&nbsp;Not Guests</option><option value='-250'>&nbsp;&nbsp;Not Main Admin</option><option value='-253'>&nbsp;&nbsp;Not Members</option><option value='-1'>&nbsp;&nbsp;Not PRIVATEMENU</option><option value='-3'>&nbsp;&nbsp;Not NEWSLETTER</option></optgroup></select>",
			//todo check user_001 is correct
			'user_001'          => "<input type='text' name='user_001' value='1' maxlength='100'  id='user-001' tabindex='20' />",
			'url_001'           => "<input type='text' name='url_001' value='https://e107.org' maxlength='255'  id='url-001' class='tbox form-control' tabindex='21' pattern='^\S*$' />",
			'email_001'         => "<input type='email' name='email_001' value='me@email.com' maxlength='255'  id='email-001' class='tbox form-control' tabindex='22' />",
			'hidden_001'        => "<input type='hidden' name='hidden_001' value='hidden-value' id='hidden-001-hidden-value' />",
			//	'method_001'        => 'custom-value',
	//		'language_001'      => "<select name='language_001' id='language-001' class='tbox select form-control' tabindex='23'><option value='aa'>Afar</option><option value='ab'>Abkhazian</option><option value='af'>Afrikaans</option><option value='am'>Amharic</option><option value='ar'>Arabic</option><option value='as'>Assamese</option><option value='ae'>Avestan</option><option value='ay'>Aymara</option><option value='az'>Azerbaijani</option><option value='ba'>Bashkir</option><option value='be'>Belarusian</option><option value='bn'>Bengali</option><option value='bh'>Bihari</option><option value='bi'>Bislama</option><option value='bo'>Tibetan</option><option value='bs'>Bosnian</option><option value='br'>Brazilian</option><option value='bg'>Bulgarian</option><option value='my'>Burmese</option><option value='ca'>Catalan</option><option value='cs'>Czech</option><option value='ch'>Chamorro</option><option value='ce'>Chechen</option><option value='cn'>ChineseSimp</option><option value='tw'>ChineseTrad</option><option value='cv'>Chuvash</option><option value='kw'>Cornish</option><option value='co'>Corsican</option><option value='da'>Danish</option><option value='nl'>Dutch</option><option value='dz'>Dzongkha</option><option value='de'>German</option><option value='en'>English</option><option value='eo'>Esperanto</option><option value='et'>Estonian</option><option value='eu'>Basque</option><option value='fo'>Faroese</option><option value='fa'>Persian</option><option value='fj'>Fijian</option><option value='fi'>Finnish</option><option value='fr' selected='selected'>French</option><option value='fy'>Frisian</option><option value='gd'>Gaelic</option><option value='el'>Greek</option><option value='ga'>Irish</option><option value='gl'>Gallegan</option><option value='gn'>Guarani</option><option value='gu'>Gujarati</option><option value='ha'>Hausa</option><option value='he'>Hebrew</option><option value='hz'>Herero</option><option value='hi'>Hindi</option><option value='ho'>Hiri Motu</option><option value='hr'>Croatian</option><option value='hu'>Hungarian</option><option value='hy'>Armenian</option><option value='iu'>Inuktitut</option><option value='ie'>Interlingue</option><option value='id'>Indonesian</option><option value='ik'>Inupiaq</option><option value='is'>Icelandic</option><option value='it'>Italian</option><option value='jw'>Javanese</option><option value='ja'>Japanese</option><option value='kl'>Kalaallisut</option><option value='kn'>Kannada</option><option value='ks'>Kashmiri</option><option value='ka'>Georgian</option><option value='kk'>Kazakh</option><option value='km'>Khmer</option><option value='ki'>Kikuyu</option><option value='rw'>Kinyarwanda</option><option value='ky'>Kirghiz</option><option value='kv'>Komi</option><option value='ko'>Korean</option><option value='ku'>Kurdish</option><option value='lo'>Lao</option><option value='la'>Latin</option><option value='lv'>Latvian</option><option value='ln'>Lingala</option><option value='lt'>Lithuanian</option><option value='lb'>Letzeburgesch</option><option value='mh'>Marshall</option><option value='ml'>Malayalam</option><option value='mr'>Marathi</option><option value='mk'>Macedonian</option><option value='mg'>Malagasy</option><option value='mt'>Maltese</option><option value='mo'>Moldavian</option><option value='mn'>Mongolian</option><option value='mi'>Maori</option><option value='ms'>Malay</option><option value='gv'>Manx</option><option value='na'>Nauru</option><option value='nv'>Navajo</option><option value='ng'>Ndonga</option><option value='ne'>Nepali</option><option value='no'>Norwegian</option><option value='ny'>Chichewa</option><option value='or'>Oriya</option><option value='om'>Oromo</option><option value='pa'>Panjabi</option><option value='pi'>Pali</option><option value='pl'>Polish</option><option value='pt'>Portuguese</option><option value='ps'>Pushto</option><option value='qu'>Quechua</option><option value='ro'>Romanian</option><option value='rn'>Rundi</option><option value='ru'>Russian</option><option value='sg'>Sango</option><option value='sa'>Sanskrit</option><option value='si'>Sinhala</option><option value='sk'>Slovak</option><option value='sl'>Slovenian</option><option value='sm'>Samoan</option><option value='sn'>Shona</option><option value='sd'>Sindhi</option><option value='so'>Somali</option><option value='es'>Spanish</option><option value='sq'>Albanian</option><option value='sc'>Sardinian</option><option value='sr'>Serbian</option><option value='ss'>Swati</option><option value='su'>Sundanese</option><option value='sw'>Swahili</option><option value='sv'>Swedish</option><option value='ty'>Tahitian</option><option value='ta'>Tamil</option><option value='tt'>Tatar</option><option value='te'>Telugu</option><option value='tg'>Tajik</option><option value='tl'>Tagalog</option><option value='th'>Thai</option><option value='ti'>Tigrinya</option><option value='tn'>Tswana</option><option value='ts'>Tsonga</option><option value='tk'>Turkmen</option><option value='tr'>Turkish</option><option value='ug'>Uighur</option><option value='uk'>Ukrainian</option><option value='ur'>Urdu</option><option value='uz'>Uzbek</option><option value='vi'>Vietnamese</option><option value='cy'>Welsh</option><option value='wo'>Wolof</option><option value='xh'>Xhosa</option><option value='yi'>Yiddish</option><option value='yo'>Yoruba</option><option value='za'>Zhuang</option><option value='zu'>Zulu</option></select>",
			'media_001'         => "<div class='mediaselector-multi field-element-media'><div  class='mediaselector-container e-tip well well-small '  style='position:relative;vertical-align:top;margin-right:15px; display:inline-block; width:206px;min-height:190px;'><div id='media-001-0-path_prev' class='mediaselector-preview'></div><div class='overlay'>				    <div class='text'><a title='Add' class='btn btn-sm btn-default e-modal' data-modal-submit='true' data-modal-caption='Media Manager' data-cache='false' data-target='#uiModal' href='/e107_admin/image.php?mode=main&amp;action=dialog&amp;for=_common&amp;tagid=media-001-0-path&amp;iframe=1&amp;w=206'><i class='fas fa-plus fa-fw' ></i></a></div>				  </div></div><input type='hidden' name='media_001[0][path]' id='media-001-0-path' value='' /><input type='hidden' name='mediameta_media_001[0][path]' id='media-001-0-path-meta' /></div>",

			// Test Dropdown Multiple.
			'dropdown_003'      => "<select name='dropdown_003[]' id='dropdown-003' class='tbox select form-control' tabindex='25' multiple='multiple'><option value='0' selected='selected'>Default Area</option><option value='1'>Default Area - Title</option><option value='4'>Default Area - Title/Summary</option><option value='2'>Sidebar - Othernews</option><option value='3'>Sidebar - Othernews 2</option><option value='5'>Carousel</option><option value='6'>News Grid Menu</option></select>",
			'dropdown_004'      => "<select name='dropdown_004[]' id='dropdown-004' class='tbox select form-control' tabindex='26' multiple='multiple'><option value='noindex' data-title='Prevent search engines from indexing this item.'>NoIndex</option><option value='nofollow' data-title='Prevent search engines from following links in this item.'>NoFollow</option><option value='noarchive' data-title='Prevent cached copies of this item from appearing in search results.'>NoArchive</option><option value='noimageindex' data-title='Prevent search engines from indexing images of this item.'>NoImageIndex</option></select>",
			//	'lanlist_001'       => 'German', // only works with multiple languages installed.
		);

		foreach($this->_fields as $field=>$att)
		{

			if(!isset($expected[$field]))
			{

				continue;
				//	echo $result;
				//	echo "\n\n";
				//	$this->expectExceptionMessage('\$expected value for \$field not set in script');
				//	$this->expectExceptionMessage($result);
			}


			$value = $this->_values[$field];
			$result  = $frm->renderElement($field, $value, $att);

			$result = str_replace(array("\n", "\r"), "", $result);

			// ignore tabindex.
			$result = preg_replace("/tabindex='[0-9]*'/", '', $result);
			$expect = preg_replace("/tabindex='[0-9]*'/", '', $expected[$field]);

			self::assertEquals($expect, $result, 'Field: '.$field);
		}


	}

	public function testRenderElementDropdown()
	{


			$result  = $this->_frm->renderElement('dropdown_004', '', $this->_fields['dropdown_004']);

			$result = str_replace(array("\n", "\r"), "", $result);

			$expected = "<select name='dropdown_004[]' id='dropdown-004' class='tbox select form-control' multiple='multiple'><option value='noindex' data-title='Prevent search engines from indexing this item.'>NoIndex</option><option value='nofollow' data-title='Prevent search engines from following links in this item.'>NoFollow</option><option value='noarchive' data-title='Prevent cached copies of this item from appearing in search results.'>NoArchive</option><option value='noimageindex' data-title='Prevent search engines from indexing images of this item.'>NoImageIndex</option></select>";
		
			self::assertSame($expected, $result);
	}

	public function testRenderValueUserclassesInline()
	{

			$field = array('title'=>'Userclasses',   'type'=>'userclasses', 'inline'=>true);
			$result  = $this->_frm->renderValue('uc', 252, $field,999);

			$result = str_replace(array("\n", "\r"), "", $result);

			$tags = e107::getParser()->getTags($result,'a');

			self::assertNotEmpty($tags['a'][0]);

			$expected = array (
				'class'          => 'e-tip e-editable editable-click ',
				'data-placement' => 'bottom',
				'data-value'     => ',252',
				'data-name'      => 'uc',
				'data-source'    => '[{"value":0,"text":"Everyone (public)"},{"value":252,"text":"Guests"},{"value":255,"text":"No One (inactive)"},{"value":253,"text":"Members"},{"value":254,"text":"Admin"},{"value":250,"text":"Main Admin"},{"value":249,"text":"Admins and Mods"},{"value":2,"text":"CONTACT PEOPLE"},{"value":248,"text":"Forum Moderators"},{"value":1,"text":"PRIVATEMENU"},{"value":3,"text":"NEWSLETTER"}]',
				'title'          => 'Edit Userclasses',
				'data-type'      => 'checklist',
				'data-pk'        => '999',
				'href'           => '#',
			);

			foreach($expected as $k=>$value)
			{
				self::assertSame($value, $tags['a'][0][$k], "Failed '$k' is not the same");
			}

			self::assertNotEmpty($tags['a'][0]['data-token']);
			self::assertNotEmpty($tags['a'][0]['data-url']);


	}

	public function testRenderValueUserclassesInlineHeldClassOutsideClasslist()
	{

			$field = array('title'=>'Userclasses', 'type'=>'userclasses', 'inline'=>true, 'readParms'=>'classlist=classes,new&defaultLabel=--');
			$result  = $this->_frm->renderValue('uc', '253', $field, 999);

			$result = str_replace(array("\n", "\r"), "", $result);

			$tags = e107::getParser()->getTags($result,'a');

			self::assertNotEmpty($tags['a'][0]);
			self::assertSame(',253', $tags['a'][0]['data-value']);
			self::assertStringContainsString('{"value":253,"text":"Members"}', $tags['a'][0]['data-source'], 'Members (253) is held by the record but missing from the inline checklist, so it cannot be ticked and is dropped on save.');

	}

	public function testRenderValueUserclassInlineHeldClassOutsideClasslist()
	{

			$field = array('title'=>'Userclass', 'type'=>'userclass', 'inline'=>true, 'readParms'=>'classlist=classes,new');
			$result  = $this->_frm->renderValue('uc', '253', $field, 999);

			$result = str_replace(array("\n", "\r"), "", $result);

			$tags = e107::getParser()->getTags($result,'a');

			self::assertNotEmpty($tags['a'][0]);
			self::assertSame('select', $tags['a'][0]['data-type']);
			self::assertSame('253', $tags['a'][0]['data-value']);
			self::assertStringContainsString('{"value":253,"text":"Members"}', $tags['a'][0]['data-source'], 'The single-class editor must offer the class the record holds, or saving replaces it with whichever option the browser preselected.');

	}

	public function testRenderValueUserclassesInlineStoredValueWithWhitespace()
	{

			$field = array('title'=>'Userclasses', 'type'=>'userclasses', 'inline'=>true, 'readParms'=>'classlist=classes,new&defaultLabel=--');
			$result  = $this->_frm->renderValue('uc', '253, 1', $field, 999);

			$result = str_replace(array("\n", "\r"), "", $result);

			$tags = e107::getParser()->getTags($result,'a');

			self::assertNotEmpty($tags['a'][0]);
			self::assertStringContainsString('{"value":253,"text":"Members"}', $tags['a'][0]['data-source']);
			self::assertSame(1, substr_count($tags['a'][0]['data-source'], '"text":"PRIVATEMENU"'), 'A class already in the classlist must not be offered twice.');

	}

	public function testInlineTokenGeneratedOnlyOnce()
	{
		$method = new ReflectionMethod('e_form', 'inlineToken');

		$results = [];
		$results[] = $method->invoke($this->_frm);
		$results[] = $method->invoke($this->_frm);

		self::assertEquals($results[0], $results[1],
			"Generated tokens differ. Watch out for performance penalty!");
	}


	public function testRenderLink()
	{
		$tests = array(
			0   => array(
				'value'     => 'Some text',
				'parms'     => array('link'=>'myurl.php', 'target'=>'blank'),
				'expected'  => "<a class='e-tip' rel='external' href='myurl.php' title='Quick View'>Some text</a>"
			),
			1   => array(
				'value'     => 'Some text',
				'parms'     => array('link'=>'myurl.php?id=[id]', 'target'=>'modal'),
				'expected'  => "<a class='e-tip' href='myurl.php?id=3' title='Quick View' data-toggle='modal' data-bs-toggle='modal' data-cache='false' data-target='#uiModal'>Some text</a>"
			),
			2   => array(
				'value'     => 'Some text',
				'parms'     => array('link'=>'url_001', 'target'=>'blank'),
				'expected'  => "<a class='e-tip' rel='external' href='https://e107.org' title='Quick View'>Some text</a>"
			),
			3   => array(
				'value'     => 'Some text',
				'parms'     => array('link'=>'myurl.php?country=[country_001]', 'target'=>'dialog'),
				'expected'  => "<a class='e-tip e-modal' href='myurl.php?country=au' title='Quick View'>Some text</a>"
			),
		/*	4   => array(
				'value'     => 'Some text',
				'parms'     => array('url'=>'rss', 'title'=>'Click Here'),
				'expected'  => "<a class='e-tip'  href='".e_HTTP."feed/rss-sefurl/rss/5'  title='Click Here' >Some text</a>"
			)*/


		);

		try
		{
			/** @var e_admin_model $model */
			$model = $this->make('e_admin_model');
		}
		catch (Exception $e)
		{
			self::fail("Couldn't load e_admin_model object");
		}

		$model->setData($this->_values);

		$model->setData('rss_url', 'rss-sefurl');
		$model->setData('rss_topicid', '5');

		e107::setRegistry('core/adminUI/currentListModel', $model);
		e107::setRegistry('core/adminUI/currentPlugin', 'rss_menu');

		foreach($tests as $t)
		{
			$result = $this->_frm->renderLink($t['value'], $t['parms'], 3);
			self::assertEquals($t['expected'],$result);
		}

	}

	/**
	 * The offset a list is asked for reaches its page links as a number, whatever the address held.
	 *
	 * @see e_form::renderListForm()
	 */
	public function testAListGivesItsPageLinksANumberAsOffset()
	{
		$tree = new e_tree_model();
		$tree->setNode(1, new e_model(array('probe_id' => 1)))->setTotal(30);

		$html = $this->_frm->renderListForm(array('core-probe' => array(
			'id'         => 'core-probe',
			'pid'        => 'probe_id',
			'legend'     => 'Probe',
			'fields'     => array('probe_id' => array('title' => 'ID', 'type' => 'number', 'data' => 'int')),
			'perPage'    => 10,
			'from'       => '10}<b>OFFSET</b>{X',
			'head_query' => 'mode=main&action=list&field=[FIELD]&asc=[ASC]&from=[FROM]',
			'np_query'   => 'mode=main&action=list',
		)), array('core-probe' => $tree));

		self::assertStringNotContainsString('<b>OFFSET</b>', $html);
		self::assertStringContainsString('nextprev', $html, 'the list still draws its page links');
	}

	/**
	 * The offset a grid is asked for reaches its page links as a number, whatever the address held.
	 *
	 * @see e_form::renderGridForm()
	 */
	public function testAGridGivesItsPageLinksANumberAsOffset()
	{
		$tree = new e_tree_model();
		$tree->setNode(1, new e_model(array('probe_id' => 1, 'options' => '-')))->setTotal(30);

		$html = $this->_frm->renderGridForm(array('core-probe' => array(
			'id'       => 'core-probe',
			'pid'      => 'probe_id',
			'legend'   => 'Probe',
			'fields'   => array(
				'checkboxes' => array('title' => '', 'type' => null),
				'probe_id'   => array('title' => 'ID', 'type' => 'number', 'data' => 'int'),
				'options'    => array('title' => '', 'type' => null),
			),
			'grid'     => array('title' => 'probe_id', 'image' => 'probe_id', 'perPage' => 10, 'carousel' => false),
			'perPage'  => 10,
			'from'     => '10}<b>OFFSET</b>{X',
			'np_query' => 'mode=main&action=grid',
		)), array('core-probe' => $tree));

		self::assertStringNotContainsString('<b>OFFSET</b>', $html);
		self::assertStringContainsString('nextprev', $html, 'the grid still draws its page links');
	}

	/**
	 * Loads snipper from e107_themes/bootstrap/snippets/form_checkbox.html
	 */
	/**
	 * @see https://github.com/e107inc/e107/issues/5674
	 */
	public function testColumnSelectorIconUsesToGlyph()
	{
		$columns = [
			'col_a' => ['title' => 'Column A', 'type' => 'text'],
		];

		$result = $this->_frm->columnSelector($columns, ['col_a']);
		$expected = e107::getParser()->toGlyph('fa-sliders.glyph');

		self::assertStringContainsString($expected, $result,
			'Column selector icon should be rendered through toGlyph(), not hardcoded');
	}

	/**
	 * @return array
	 */
	public function columnTitles()
	{
		defined('COLUMN_LAN_STAR') || define('COLUMN_LAN_STAR', '<i class="fa fa-star"></i> Star &amp; more');

		return array(
			'a language term'       => array('COLUMN_LAN_STAR', '<i class=&quot;fa fa-star&quot;></i> Star &amp; more', '<i class="fa fa-star"></i> Star &amp; more'),
			'an ampersand'          => array('R&amp;D', 'R&amp;D', 'R&amp;D'),
			'a plus and a percent'  => array('C++ 50%25', 'C++ 50%25', 'C++ 50%25'),
			'percent codes'         => array('%3Cem%3Etea%3C/em%3E', '%3Cem%3Etea%3C/em%3E', '%3Cem%3Etea%3C/em%3E'),
			'quotes'                => array('The "best" one', 'The &quot;best&quot; one', 'The "best" one'),
			'an icon'               => array("<i class='fa fa-star'></i> Star", "<i class='fa fa-star'></i> Star", "<i class='fa fa-star'></i> Star"),
			'an icon and a space'   => array('<i class="fa fa-star"></i>&nbsp;Star', '<i class=&quot;fa fa-star&quot;></i>&nbsp;Star', '<i class="fa fa-star"></i>&nbsp;Star'),
		);
	}

	/**
	 * @dataProvider columnTitles
	 * @param string $title
	 * @param string $tooltip
	 * @param string $label
	 */
	public function testTheColumnMenuShowsAWholeTitle($title, $tooltip, $label)
	{
		$result = $this->_frm->columnSelector(array('col_a' => array('title' => $title, 'type' => 'text')), array('col_a'));

		self::assertStringContainsString('<a href=\'#\' title="' . $tooltip . '">', $result);
		self::assertStringContainsString('<span>' . $label . '</span></label>', $result);
	}

	/**
	 * uc_checkbox() hands $current_value straight to _uc_checkbox_cb(), which
	 * branches on is_array() and so has to answer both shapes. uc_select()
	 * accepts the array form for the same field, and admin_ui hands classes
	 * around as arrays, so a caller reaching for either is doing nothing
	 * unusual.
	 */
	public function testUcCheckboxTakesTheArrayFormOfTheCurrentValue()
	{
		$options = 'public,member,nobody';

		$fromString = $this->_frm->uc_checkbox('e107help_classes', (string) e_UC_MEMBER, $options);
		$fromArray = $this->_frm->uc_checkbox('e107help_classes', array(e_UC_MEMBER), $options);

		self::assertStringContainsString("checked='checked'", $fromString,
			'precondition: the comma-separated form ticks the class it names');
		self::assertSame($fromString, $fromArray,
			'the array form has to tick the same boxes as the string form');
	}

	/**
	 * {@see e_form::get_attributes()} writes tabindex inside single quotes, so a value it does not coerce closes the attribute.
	 */
	public function testTabindexCannotEscapeItsOwnAttribute()
	{
		$result = $this->_frm->text('author_name', '', 100, "tabindex=1' autofocus onfocus=alert(1)");

		self::assertStringContainsString("tabindex='1'", $result,
			'a numeric tabindex still renders unchanged');
		self::assertStringNotContainsString('onfocus', $result,
			'the value broke out of tabindex and added an event handler: ' . $result);
	}

	/**
	 * Only the news addon gives its related items a date, so a page item must list without one.
	 */
	public function testRenderRelatedListsAPageThatCarriesNoDate()
	{
		$tag = 'related_date_probe';
		$this->havePage('related_date_probe_page', array('page_metakeys' => $tag, 'menu_image' => '{e_MEDIA_IMAGE}2026-12/related.jpg'));

		self::assertNotNull(e107::getAddon('page', 'e_related'), 'precondition: the page plugin offers related items');

		$text = $this->_frm->renderRelated(array('types' => 'page', 'limit' => 5), $tag, array());

		self::assertStringContainsString('related_date_probe_page', $text);
	}

	/**
	 * @return array[] a stored text, then how its inline-edit link carries it
	 */
	public function textsInBrackets()
	{
		return array(
			array('[Solved]', "[Solved]\n"),
			array('{a: 1}', "{a: 1}\n"),
			array("[1, 2] \n", "[1, 2] \n\n"),
			array('[Solved] How do I', '[Solved] How do I'),
			array('Choose [one]', 'Choose [one]'),
			array('007', '007'),
			array('', ''),
		);
	}

	/**
	 * A value or a key that stands in brackets has a line break after it in its inline-edit link; any other is as it was.
	 *
	 * @dataProvider textsInBrackets
	 */
	public function testATextInBracketsHasALineBreakAfterItInItsInlineLink($stored, $expected)
	{
		$valueOf = function ($html, $name = 'data-value')
		{
			return $this->parsedCell($html)->getElementsByTagName('a')->item(0)->getAttribute($name);
		};

		foreach(array('text', 'textarea', 'select') as $type)
		{
			self::assertSame($expected, $valueOf($this->_frm->renderInline('town', 1, 'Town', $stored, 'x', $type)), $type);
		}

		self::assertSame($expected, $valueOf($this->_frm->renderValue('town', $stored, array('type' => 'text', 'title' => 'Town', 'inline' => true), 1)));
		self::assertSame($expected, $valueOf($this->_frm->renderValue('town', $stored, array('type' => 'tags', 'title' => 'Town', 'inline' => true), 1)));
		self::assertSame($expected, $valueOf($this->_frm->renderInline('town', $stored, 'Town', 'x', 'x'), 'data-pk'));
		self::assertSame($expected, $valueOf($this->_frm->renderValue('town', 'x', array('type' => 'tags', 'title' => 'Town', 'inline' => true), $stored), 'data-pk'));
	}

	/**
	 * @return array[] a text as it is stored, then the data-value of its inline-edit link
	 */
	public function storedTextsAndTheirBoxes()
	{
		return array(
			array('plain', 'plain'),
			array('5&quot; x 7&quot; &amp; more', '5" x 7" & more'),
			array('It&#039;s open', "It's open"),
			array('&amp;amp;', '&amp;'),
			array('10%ab 50 Euro', '10%ab 50 Euro'),
			array('My%20file.pdf', 'My%20file.pdf'),
			array('Sale <span class=&quot;lead&quot;>now</span>', 'Sale <span class="lead">now</span>'),
			array('&#91;1, 2&#93;', "[1, 2]\n"),
		);
	}

	/**
	 * The box that a list opens for a text holds it as the box in the field's form does.
	 *
	 * @dataProvider storedTextsAndTheirBoxes
	 */
	public function testTheBoxInAListHoldsATextAsTheBoxInItsFormDoes($stored, $expected)
	{
		foreach(array('text', 'textarea', 'tags') as $type)
		{
			$html = $this->_frm->renderValue('town', $stored, array('type' => $type, 'title' => 'Town', 'inline' => true), 1);
			self::assertSame($expected, $this->parsedCell($html)->getElementsByTagName('a')->item(0)->getAttribute('data-value'), $type);
		}
	}

	/**
	 * A column that a method draws opens its text like any other, also where the page's controller keeps no model.
	 */
	public function testAColumnThatAMethodDrawsOpensItsTextAsItsFormDoes()
	{
		require_once(e_HANDLER.'admin_ui.php');
		require_once(__DIR__.'/fixtures/InlineMethodFormProbeFixture.php');
		$form = new InlineMethodFormProbeFixture();

		foreach(array(null, $this->make('e_admin_controller_ui', array('getModel' => null))) as $controller)
		{
			$form->controller = $controller;
			$html = $form->renderValue('town', '5&quot; x 7&quot;', array('type' => 'method', 'field' => 'town', 'title' => 'Town', 'inline' => true), 1);
			self::assertSame('5" x 7"', $this->parsedCell($html)->getElementsByTagName('a')->item(0)->getAttribute('data-value'));
		}
	}

	public function testAPluginsOwnOptionNamedDeclarationStaysADataAttribute()
	{
		$html = $this->_frm->renderInline('town', 1, 'Town', '5&quot;', '5&quot;', 'text', null, array('declaration' => 'by law'));
		$link = $this->parsedCell($html)->getElementsByTagName('a')->item(0);

		self::assertSame('by law', $link->getAttribute('data-declaration'));
		self::assertSame('5"', $link->getAttribute('data-value'));
	}

	/**
	 * A list may show a text shortened, or a link's address with its ampersands as stored; the box holds all of it.
	 */
	public function testTheBoxInAListHoldsAllOfAShortenedTextAndAnAddressAsStored()
	{
		$linkFor = function ($stored, $field)
		{
			return $this->parsedCell($this->_frm->renderValue('town', $stored, $field + array('type' => 'text', 'title' => 'Town', 'inline' => true), 1))->getElementsByTagName('a')->item(0);
		};

		$shortened = $linkFor('A long name of a town', array('readParms' => 'truncate=6'));
		self::assertNotSame('A long name of a town', $shortened->textContent);
		self::assertSame('A long name of a town', $shortened->getAttribute('data-value'));

		self::assertSame('page.php?a=1&amp;b=2', $linkFor('page.php?a=1&amp;b=2', array('linkAddress' => true))->getAttribute('data-value'));
	}

	/**
	 * A group's label and an IP address's tooltip are read as written, quotes and entities included.
	 */
	public function testALabelOrTooltipIsReadAsWritten()
	{
		foreach(array("What's \"new\" & old" => "What's \"new\" & old", 'What&#039;s new &amp; old' => "What's new & old") as $written => $read)
		{
			$page = $this->parsedCell('<select>'.$this->_frm->optgroup_open($written).'</optgroup></select>'.$this->_frm->renderValue('ban_ip', $written, array('type' => 'ip')));

			self::assertSame($read, $page->getElementsByTagName('optgroup')->item(0)->getAttribute('label'), $written);
			self::assertSame($read, $page->getElementsByTagName('span')->item(0)->getAttribute('title'), $written);
		}
	}

	public function testTheBreadcrumbsHomeIconBringsItsOwnWidthAndColourWithoutFontAwesome()
	{
		$link = $this->breadcrumbHomeLink(array(array('text' => 'News', 'url' => 'news.php')));
		$icon = $link->getElementsByTagName('svg')->item(0);

		self::assertNotNull($icon, 'precondition: no Font Awesome, so the icon is the inline one');
		self::assertSame('1em', $icon->getAttribute('width'));
		self::assertSame('currentColor', $icon->getAttribute('fill'));
	}

	public function testAThemesOwnHomeIconReplacesTheBreadcrumbs()
	{
		$link = $this->breadcrumbHomeLink(array('home' => array('icon' => 'Home'), array('text' => 'News', 'url' => 'news.php')));

		self::assertSame('Home', $link->textContent);
		self::assertSame(0, $link->getElementsByTagName('svg')->length);
	}

	/**
	 * @param array $crumbs
	 * @return DOMElement the breadcrumb's first link, printed as on a theme without Font Awesome
	 */
	private function breadcrumbHomeLink(array $crumbs)
	{
		$breadcrumb = Closure::bind(function (array $crumbs)
		{
			$fontAwesome = $this->_fontawesome;
			$this->_fontawesome = false;

			try
			{
				return $this->breadcrumb($crumbs, true);
			}
			finally
			{
				$this->_fontawesome = $fontAwesome;
			}
		}, $this->_frm, e_form::class);

		return $this->parsedCell($breadcrumb($crumbs))->getElementsByTagName('a')->item(0);
	}
}

class ArrayFieldProbe
{
	/**
	 * @return string a box with the array as JSON
	 */
	public function draw(array $array)
	{
		foreach($array as $key => $value)
		{
			$array[$key] = (is_string($value) && strpos($value, 'a:') === 0) ? e107::unserialize($value) : $value;
		}

		return e107::getForm()->textarea('body', json_encode($array));
	}
}
