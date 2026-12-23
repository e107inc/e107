<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A name or a short description that may hold icons and layout, where a page prints it from the row.
 */
class nameWithLayoutTest extends \Codeception\Test\Unit
{
	use \Test\SitelinkRows;

	const ICONS = 'k7n <i class="fa fa-coffee" aria-hidden="true"></i><svg class="bi" viewBox="0 0 9 9" role="img"><path d="M1 1h7v7z"/></svg> <button type="button" class="btn" data-toggle="collapse">Tea</button>';

	const SHOWN = 'k7n <i class="fa fa-coffee" aria-hidden="true"></i><svg class="bi" viewbox="0 0 9 9" role="img"><path d="M1 1h7v7z"></path></svg> <span class="btn">Tea</span>';

	const OLDER = 'k7n <img alt=&quot;x&quot;&#039; onmouseover=go() y&quot; src=&quot;/tea.png&quot;><b class=&quot;k7n&quot; ontoggle=go()>Tea</b><svg onload=go()></svg>';

	const CHAT = '<span class="chat" onclick="openChat()">Chat</span>';

	protected function _before()
	{
		require_once(e_CORE.'shortcodes/batch/navigation_shortcodes.php');
		require_once(e_CORE.'shortcodes/single/sitelinks_alt.php');

		\Test\CommandLineClasses::judge();
	}

	protected function _after()
	{
		\Test\CommandLineClasses::restore();
	}

	/**
	 * @return array[] a text, and what a page gets where that differs
	 */
	public function texts()
	{
		return array(
			'no text'                    => array(null),
			'an icon beside a colon'     => array('<i class="fa fa-table" aria-hidden="true"></i> Data: exports'),
			'an icon with a label'       => array('<i class="fa fa-table" aria-label="Tea"></i>'),
			'a drawing'                  => array('<svg class="bi" viewBox="0 0 9 9" role="img" aria-label="Tea"><path d="M1 1h7v-7z" stroke-width="1.5"/></svg> Tea', '<svg class="bi" viewbox="0 0 9 9" role="img" aria-label="Tea"><path d="M1 1h7v-7z" stroke-width="1.5"></path></svg> Tea'),
			'a drawing with a gradient'  => array('<svg><defs><linearGradient id="g"><stop offset="0" stop-color="#fff"/></linearGradient></defs><rect fill="url(#g)"/></svg>', '<svg><defs><lineargradient id="g"><stop offset="0" stop-color="#fff"></stop></lineargradient></defs><rect fill="url(#g)"></rect></svg>'),
			'a drawing file as it is'    => array('<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg"><style>.a{fill:#FFF;}</style><circle class="a" r="4"/></svg>', '<svg><circle class="a" r="4"></circle></svg>'),
			'gradients that share parts' => array('<svg><lineargradient id="a"></lineargradient><lineargradient id="b" xlink:href="#a"></lineargradient><radialgradient href="#a"></radialgradient><pattern href="#a"></pattern></svg>'),
			'parts from another file'    => array('<svg><lineargradient href="a.svg#a"></lineargradient><pattern xlink:href="{e_THEME}a.svg#a"></pattern></svg>', '<svg><lineargradient></lineargradient><pattern></pattern></svg>'),
			'a drawing in lines'         => array("<svg><path d=\"M1\n1 h7\" fill=\"U\nRL(a.svg)\"></path></svg>", "<svg><path d=\"M1\n1 h7\"></path></svg>"),
			'a drawing on the page'      => array('<svg><use xlink:href="#tea"></use></svg>'),
			'a drawing of the theme'     => array('<svg><use href="{e_THEME}tea/img/icons.min.svg#tea-2"></use></svg>'),
			'a drawing from elsewhere'   => array('<svg><use href="/icons.svg#tea"></use><use href="{e_MEDIA}icons.svg#tea"></use><use href="{e_THEME}../icons.svg#tea"></use></svg>', '<svg><use></use><use></use><use></use></svg>'),
			'an address in a colour'     => array('<svg><path fill="url(a.svg#a)" stroke="{TEA}" d="M1"></path></svg>', '<svg><path d="M1"></path></svg>'),
			'a link to a drawing'        => array('<svg><path href="#tea"></path></svg>', '<svg><path></path></svg>'),
			'text in a drawing'          => array('<svg><text x="1"><b>Tea</b></text></svg>', '<svg><text x="1">Tea</text></svg>'),
			'a frame in a drawing'       => array('<svg><iframe src="https://example.com/"></iframe></svg><b>Tea</b>', '<svg></svg><b>Tea</b>'),
			'a part without its drawing' => array('<path d="M1"></path><i class="a" d="M1"></i><b>Tea</b>', '<i class="a"></i><b>Tea</b>'),
			'an icon element'            => array('<ion-icon name="heart" size="large"></ion-icon><iconify-icon icon="mdi:home"></iconify-icon> Tea'),
			'another name on one'        => array('<ion-icon name="//example.com" icon="heart"></ion-icon> Tea', '<ion-icon></ion-icon> Tea'),
			'an icon by its data'        => array('<i data-feather="activity"></i><span data-lucide="a-b"></span><svg data-icon="mdi:home"></svg> Tea'),
			'an address as an icon'      => array('<i data-feather="//example.com"></i><b data-icon="heart">Tea</b>', '<i></i><b>Tea</b>'),
			'a picture in the text'      => array('<img src="data:image/png;base64,iVBORw0KGgo=" alt="" aria-hidden="true"> Tea'),
			'the other kinds'            => array('<img src="data:image/gif;base64,R0lG" border="0"><img src="data:image/jpeg;base64,R0lG"><img src="data:image/jpg;base64,R0lG"><img src="data:image/webp;base64,R0lG">'),
			'a picture as a part of one' => array('<picture><source src="data:image/png;base64,iVBO" type="image/png"><img srcset="/tea.png 2x" src="/tea.png" aria-hidden="true"></picture>', '<picture><source src="#---sanitized---#" type="image/png"><img src="/tea.png" aria-hidden="true"></picture>'),
			'a drawing as a picture'     => array('<img src="data:image/svg+xml;base64,iVBORw0KGgo=" aria-hidden="true"> Tea', '<img src="#---sanitized---#" aria-hidden="true"> Tea'),
			'a picture in two sizes'     => array('<picture><source srcset="/tea.webp 1x, {e_MEDIA}tea@2x.webp 2x" type="image/webp"><img src="/tea.png" alt=""></picture>'),
			'every kind of picture'      => array("<picture><source srcset=\"https://example.com/tea.avif 9w,\n/tea.gif 18w\"><source srcset=\"/tea.jpg, /tea.jpeg 2x, /tea.png 3x\"><source srcset=\"/tea.svg\"></picture>"),
			'an address in its sizes'    => array('<picture><source srcset="/tea.png, /tea.php?a=1"><source srcset="data:tea.png"><img src="/tea.png"></picture>', '<picture><source><source><img src="/tea.png"></picture>'),
			'older layout'               => array('<center><font color="red" size="2" face="Arial">Tea</font></center><table bgcolor="#fff"><tr valign="top"><td nowrap align="left" height="9">Tea</td></tr></table><ion-icon></ion-icon>', '<center><font color="red" size="2" face="Arial">Tea</font></center><table bgcolor="#fff"><tr valign="top"><td nowrap align="left" height="9">Tea</td></tr></table><ion-icon></ion-icon>'),
			'every older tag'            => array('<ion-icon></ion-icon><acronym>Tea</acronym><bdi>Tea</bdi><bdo>Tea</bdo><big>Tea</big><blink>Tea</blink><del>Tea</del><dfn>Tea</dfn><kbd>Tea</kbd><mark>Tea</mark><marquee>Tea</marquee><nobr>Tea</nobr><q>Tea</q><s>Tea</s><samp>Tea</samp><strike>Tea</strike><time>Tea</time><tt>Tea</tt><var>Tea</var>Tea<wbr>Milk<table><col width="9"><tfoot><tr><td>Tea</td></tr></tfoot></table>'),
			'its attributes'             => array('<ion-icon></ion-icon><table border="1" width="9"><tr><td>Tea<br clear="all"><hr noshade size="1"><img hspace="4" vspace="4"></td></tr></table><p dir="rtl" hidden="">Tea</p><time datetime="2026">Tea</time>'),
			'every part of a drawing'    => array('<svg><clippath></clippath><ellipse></ellipse><g></g><line></line><mask></mask><pattern></pattern><polygon></polygon><polyline></polyline><radialgradient></radialgradient><symbol></symbol><tspan></tspan></svg>Tea'),
			'its measures'               => array('<svg><path clip-path="1" clip-rule="1" clippathunits="1" color="1" cx="1" cy="1" d="1" display="1" dominant-baseline="1" dx="1" dy="1" fill="1" fill-opacity="1" fill-rule="1" focusable="1" font-family="1" font-size="1" font-style="1" font-weight="1" fr="1" fx="1" fy="1" gradienttransform="1" gradientunits="1" height="1" letter-spacing="1" mask="1" maskcontentunits="1" maskunits="1" offset="1" opacity="1" overflow="1" paint-order="1" pathlength="1" patterncontentunits="1" patterntransform="1" patternunits="1" points="1" preserveaspectratio="1" r="1" refx="1" refy="1" rotate="1" rx="1" ry="1" shape-rendering="1" spreadmethod="1" stop-color="1" stop-opacity="1" stroke="1" stroke-dasharray="1" stroke-dashoffset="1" stroke-linecap="1" stroke-linejoin="1" stroke-miterlimit="1" stroke-opacity="1" stroke-width="1" text-anchor="1" textlength="1" transform="1" transform-origin="1" vector-effect="1" version="1" viewbox="1" visibility="1" width="1" x="1" x1="1" x2="1" y="1" y1="1" y2="1"></path></svg>Tea'),
			'more and less'              => array('<details open=""><summary>Tea</summary><ins>Milk</ins></details><progress value="7" max="9">7</progress><meter value="7" min="1" max="9" low="2" high="8" optimum="7">7</meter>'),
			'a button'                   => array('<button type="button" class="btn" title="Milk" data-toggle="collapse" data-target="#a">Tea</button>', '<span class="btn" title="Milk">Tea</span>'),
			'a button in capitals'       => array('<?XML version="1.0"?><BUTTON class="btn">Tea</BUTTON>', '<span class="btn">Tea</span>'),
			'a role without a meaning'   => array('<table role="presentation"><tr><td role="none">Tea</td></tr></table><i role="iconpicker"></i>', '<table role="presentation"><tr><td role="none">Tea</td></tr></table><i></i>'),
			'a menu'                     => array('<a class="btn" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Tea</a>', '<a class="btn" href="#">Tea</a>'),
			'a form'                     => array('<form action="https://example.com/"><input name="a"></form><b class="a" data-a="1">Tea</b>', '<b class="a">Tea</b>'),
			'an event attribute'         => array(self::CHAT, '<span class="chat">Chat</span>'),
			'one on a drawing'           => array('<svg onload="go()"><path onclick="go()"/></svg>Tea', '<svg><path></path></svg>Tea'),
			'an animated address'        => array('<svg><animate attributeName="href" to="javascript:go()"/></svg><b>Tea</b>', '<svg></svg><b>Tea</b>'),
		);
	}

	/**
	 * @dataProvider texts
	 * @param string|null $text
	 * @param string|null $shown
	 */
	public function testAPageGetsTheLayoutOfAText($text, $shown = null)
	{
		$shown = ($shown === null) ? $text : $shown;

		self::assertSame($shown, e107::getParser()->storedLayoutWithoutScript($text));

		if($text !== null)
		{
			self::assertSame(html_entity_decode($shown, ENT_QUOTES, 'UTF-8'), html_entity_decode(e107::getParser()->storedLayoutWithoutScript(str_replace(array('"', "'"), array('&quot;', '&#039;'), $text)), ENT_QUOTES, 'UTF-8'));
		}
	}

	/**
	 * @return array[] an icon with one more attribute, whose value stands for %s
	 */
	public function namedIcons()
	{
		return array(
			array('<i data-feather="activity"%s></i>'), array('<span data-lucide="activity"%s></span>'), array('<svg data-icon="activity"%s></svg>'),
			array('<iconify-icon icon="mdi:home"%s></iconify-icon>'), array('<ion-icon name="heart"%s></ion-icon>'),
		);
	}

	/**
	 * @dataProvider namedIcons
	 * @param string $icon
	 */
	public function testANamedIconKeepsPlainValues($icon)
	{
		$tp = e107::getParser();

		self::assertSame(sprintf($icon, ' class="a b" title="Tea, 5 %"'), $tp->storedLayoutWithoutScript(sprintf($icon, ' class="a b" title="Tea, 5 %"')));

		foreach(array('Tea" b="', 'Tea &amp; milk', '&amp;quot;', '&lt;b', 'b&gt;', '{TEA', 'TEA}', '[b', 'b]', '__E_PARSER_CLEAN_HTML_CURLY_OP&#10;EN__TEA', 'TEA__E_PARSER_CLEAN_HTML_CURLY_CLO&#10;SED__') as $value)
		{
			self::assertSame(sprintf($icon, ''), $tp->storedLayoutWithoutScript(sprintf($icon, " title='".$value."' class='".$value."' width='".$value."'")), $value);
		}
	}

	public function testNoDataAttributeIsLeftWhateverStandsInIt()
	{
		foreach(array_merge(range(0, 31), array(92, 127)) as $byte)
		{
			self::assertSame('<span>Tea</span>', e107::getParser()->storedLayoutWithoutScript("<button data-loading-text='&lt;".chr($byte)."a href=x&gt;b'>Tea</button>"), 'byte '.$byte);
		}
	}

	public function testOnlyANameOrDescriptionKeepsThem()
	{
		$tp = e107::getParser();
		$tp->storedLayoutWithoutScript('<svg></svg>');

		self::assertSame('Tea<img>', $tp->storedHtmlWithoutScript('<font>Tea</font><img aria-hidden="true">'));
		self::assertStringContainsString(' title="Tea &amp; milk"', $tp->storedHtmlWithoutScript('<i data-feather="activity" title="Tea &amp; milk"></i>'));
	}

	public function testAFrameStaysBesideWhatIsTakenOutOfADescription()
	{
		$frame = '<iframe src="https://www.youtube.com/embed/tea" width="560"></iframe>';
		$tp = e107::getParser();

		self::assertStringContainsString('youtube.com/embed/tea', $tp->storedLayoutWithoutScript(self::CHAT.$frame));
		self::assertSame('<span class="chat">Chat</span>', $tp->storedLayoutWithoutScript(self::CHAT.$frame, false));
	}

	/**
	 * @return array
	 */
	public function places()
	{
		return array(
			'a link'                         => array('aLink', false),
			'a link of an older theme'       => array('aLinkOfAnOlderTheme', false),
			'a link to the page itself'      => array('aLinkToThePageItself', false),
			'one that has a class'           => array('aLinkToThePageItselfWithAClass', false),
			'a link in an older theme\'s bar' => array('aLinkInABar', false),
			'a link in that bar\'s menus'    => array('aLinkInAMenuOfTheBar', false),
			'a custom menu\'s caption'       => array('aMenuCaption', false),
			'a forum\'s description'         => array('aForum'),
			'a download category'            => array('aDownloadCategory'),
			'a download category\'s heading' => array('aDownloadCategoryHeading'),
			'a category in a category'       => array('aDownloadCategoryBelow'),
			'a category two levels down'     => array('aDownloadCategoryFurtherBelow'),
			'a download mirror'              => array('aDownloadMirror'),
			'a forum inside a forum'         => array('aForumBelow'),
			'a FAQ category'                 => array('aFaqCategory'),
			'a FAQ category\'s heading'      => array('aFaqCategoryHeading'),
			'a news item\'s description'     => array('aNewsItem'),
			'a banner'                       => array('aBanner'),
			'a news category\'s description' => array('aNewsCategory'),
			'a text in a list'               => array('aTextInAList'),
			'a rich text in a list'          => array('aRichTextInAList'),
		);
	}

	/**
	 * @dataProvider places
	 * @param string $place the method here that prints a text there
	 * @param bool $frames whether a frame may stand there
	 */
	public function testEachPlaceKeepsLayoutAndLeavesScriptOut($place, $frames = true)
	{
		self::assertSame($frames, strpos($this->$place('Tea<iframe src="https://www.youtube.com/embed/tea"></iframe>'), 'embed/tea') !== false);
		self::assertStringContainsString(self::SHOWN, $this->$place(self::ICONS));
		self::assertStringContainsString(self::SHOWN, $this->$place(str_replace('"', '&quot;', self::ICONS)));

		$older = $this->$place(self::OLDER);

		self::assertStringContainsString('Tea', $older);
		self::assertStringNotContainsString('ontoggle', $older);
		self::assertStringNotContainsString('onload', $older);
		self::assertSame(0, preg_match('/<img[^>]*[\'"]\s*onmouseover/', $older), $older);

		$chat = $this->$place(self::CHAT);

		self::assertStringContainsString('<span class="chat">Chat</span>', $chat);
		self::assertStringNotContainsString('openChat', $chat);
	}

	private function aLink($name)
	{
		$sc = new navigation_shortcodes();
		$sc->setVars(array('link_name' => $name));

		return $sc->sc_nav_link_name();
	}

	private function aLinkOfAnOlderTheme($name)
	{
		return self::makeLink(self::linkRow(array('link_name' => $name)));
	}

	private function aLinkToThePageItself($name)
	{
		return $this->linkToThePageItself($name, '');
	}

	private function aLinkToThePageItselfWithAClass($name)
	{
		$link = $this->linkToThePageItself($name, 'k7n-on');
		self::assertStringContainsString("<span class='k7n-on'>", $link);

		return $link;
	}

	private function linkToThePageItself($name, $class)
	{
		$links = $this->make('sitelinks', array('hilite' => function ($link, $enabled = false) { return (bool) $enabled; }));
		$row = self::linkRow(array('link_name' => $name));

		return self::withParserGlobal(function () use ($links, $row, $class)
		{
			return $links->makeLink($row, false, array('linkstart' => '', 'linkstart_hilite' => '<!-- k7n -->', 'linkclass' => '', 'hilite_nolink' => 1, 'linkend' => '') + ($class === '' ? array() : array('linkclass_hilite' => $class)), false);
		});
	}

	private function aMenuCaption($caption)
	{
		$sc = e107::getScBatch('page', null, 'cpage');
		$sc->setVars(array('menu_title' => $caption));

		return $sc->sc_cmenutitle();
	}

	private function aLinkInABar($name)
	{
		return sitelinks_alt::adnav_cat($name, 'news.php', 'no_icons');
	}

	private function aLinkInAMenuOfTheBar($name)
	{
		return sitelinks_alt::adnav_main($name, 'news.php', 'no_icons');
	}

	private function aForum($description)
	{
		$sc = e107::getScBatch('viewforum', 'forum');
		$sc->setVars(array('forum_description' => $description));

		return $sc->sc_forumdescription();
	}

	private function aForumBelow($description)
	{
		$sc = e107::getScBatch('viewforum', 'forum');
		$sc->setVars(array('forum_description' => $description));

		return $sc->sc_sub_description();
	}

	private function aDownloadCategory($description)
	{
		return $this->downloads($description)->sc_download_category_description();
	}

	private function aDownloadCategoryHeading($description)
	{
		return $this->downloads($description)->sc_download_cat_main_description();
	}

	private function aDownloadCategoryBelow($description)
	{
		return $this->downloads($description)->sc_download_cat_sub_description();
	}

	private function aDownloadCategoryFurtherBelow($description)
	{
		return $this->downloads($description)->sc_download_cat_subsub_description();
	}

	private function aDownloadMirror($description)
	{
		return $this->downloads($description)->sc_download_mirror_description();
	}

	private function downloads($description)
	{
		require_once(e_PLUGIN.'download/download_shortcodes.php');

		$row = array('download_category_id' => 1, 'download_category_description' => $description);
		$sc = new download_shortcodes();
		$sc->setVars($row);
		$sc->dlsubrow = $row;
		$sc->dlsubsubrow = $row;
		$sc->mirror = array('dlmirror' => array('mirror_description' => $description));

		return $sc;
	}

	private function aFaqCategory($description)
	{
		return $this->faqs($description)->sc_faq_category_description();
	}

	private function aFaqCategoryHeading($description)
	{
		return $this->faqs($description)->sc_faq_cat_diz();
	}

	private function faqs($description)
	{
		require_once(e_PLUGIN.'faqs/faqs_shortcodes.php');

		$sc = new faqs_shortcodes();
		$sc->setVars(array('faq_info_about' => $description));

		return $sc;
	}

	private function aNewsItem($description)
	{
		$sc = e107::getScBatch('news');
		$sc->setScVar('news_item', array('news_meta_description' => $description));

		return $sc->sc_news_description();
	}

	private function aNewsCategory($description)
	{
		$sc = e107::getScBatch('news');
		$sc->setScVar('news_item', array('category_meta_description' => $description));

		return $sc->sc_news_category_description();
	}

	private function aTextInAList($text)
	{
		return e107::getForm()->renderValue('k7n', $text, array('type' => 'textarea', 'title' => 'k7n', 'noedit' => true, 'readParms' => array('noparse' => 1)), 1);
	}

	private function aRichTextInAList($text)
	{
		return e107::getForm()->renderValue('k7n', $text, array('type' => 'bbarea', 'title' => 'k7n'), 1);
	}

	private function aBanner($description)
	{
		require_once(e_PLUGIN.'banner/e_shortcode.php');

		$sc = new banner_shortcodes();

		return $sc->renderBanner(array('banner_id' => 0, 'banner_image' => 'tea.png', 'banner_description' => $description));
	}
}
