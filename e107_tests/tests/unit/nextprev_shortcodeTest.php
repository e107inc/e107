<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {NEXTPREV} parameters written into text a member wrote, which the BODY and DESCRIPTION contexts parse for shortcodes.
 */
class nextprev_shortcodeTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	public function testAPageTitleDoesNotPrintAConstantThatIsNotALanguageTerm()
	{
		self::assertNotSame('', e_ROOT);

		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=admin&url=x&pagetitle=e_ROOT|e_SYSTEM}', true);

		self::assertStringNotContainsString(e_ROOT, $html, 'A page title printed the server path: '.$html);
		self::assertStringNotContainsString(e_SYSTEM, $html, 'A page title printed the system folder: '.$html);
		self::assertStringContainsString('e_SYSTEM', $html, 'A page title that is not a language term should print as written: '.$html);
	}

	public function testAPageTitleStillPrintsALanguageTerm()
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=admin&url=x&pagetitle=LAN_EDIT|Plain}', true);

		self::assertStringContainsString(LAN_EDIT, $html);
		self::assertStringContainsString('Plain', $html);
	}

	/**
	 * @return array
	 */
	public function countsWithoutAnAmount()
	{
		return array(
			'keyed'  => array('{NEXTPREV=total=2&current=0}'),
			'legacy' => array('{NEXTPREV=2,0,0}'),
		);
	}

	/**
	 * @dataProvider countsWithoutAnAmount
	 * @param string $shortcode
	 */
	public function testARecordCountWithoutAnAmountPrintsNothing($shortcode)
	{
		self::assertSame('', e107::getParser()->parseTemplate($shortcode, true));
	}

	/**
	 * @return array
	 */
	public function hostileUrls()
	{
		return array(
			'quote breaking out of href' => array('x%22%20autofocus%20onfocus%3Dalert(1)%20x%3D%22', '" autofocus'),
			'script scheme'              => array('javascript%3Aalert(1)', 'href="javascript:'),
			'assembler, unknown module'  => array('url::x%22%20autofocus%20onfocus%3Dalert(1)%20x%3D%22/y/z', '" autofocus'),
			'route, unknown module'      => array('route::x%22%20autofocus%20onfocus%3Dalert(1)%20x%3D%22/y/z::', '" autofocus'),
		);
	}

	/**
	 * @dataProvider hostileUrls
	 * @param string $url
	 * @param string $printed
	 */
	public function testALinkAddressCannotAddMarkupOrRunScript($url, $printed)
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=1&type=page&tmpl=admin&url='.$url.'}', true);

		self::assertStringContainsString('nextprev-item', $html, 'The pagination did not render: '.$html);
		self::assertStringNotContainsString($printed, $html, 'A link address escaped its href or kept a script scheme: '.$html);
	}

	public function testALinkAddressKeepsItsQueryString()
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=1&type=page&tmpl=admin&url=page.php%3Fa%3D1--AMP--b%3D%5BFROM%5D}', true);

		self::assertStringContainsString('href="page.php?a=1&amp;b=2"', $html);
	}

	/**
	 * @return array
	 */
	public function hostileLegacyUrls()
	{
		return array(
			'quote breaking out of href' => array("x' autofocus onfocus=alert(1) x='", "' autofocus"),
			'script scheme'              => array('javascript:alert(1)', 'javascript:'),
			'assembler, unknown module'  => array("url::x' autofocus onfocus=alert(1) x='/y/z::", "' autofocus"),
		);
	}

	/**
	 * @dataProvider hostileLegacyUrls
	 * @param string $url
	 * @param string $printed
	 */
	public function testALegacyLinkAddressCannotAddMarkupOrRunScript($url, $printed)
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV=2,1,0,'.$url.'}', true);

		self::assertNotSame('', $html, 'The pagination did not render');
		self::assertStringNotContainsString($printed, $html, 'A legacy link address escaped its attribute or kept a script scheme: '.$html);
	}

	public function testALinkAddressWithAByteThatIsNotUtf8StillLinks()
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=1&type=page&tmpl=admin&url=search.php%3Fq%3Dcaf%E9--AMP--r%3D%5BFROM%5D}', true);

		self::assertStringContainsString('href="search.php?q=caf%E9&amp;r=2"', $html);
	}

	public function testALegacyAssemblerAddressStillLinks()
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV=30,10,0,url::news/list/items::page=[FROM]}', true);

		self::assertSame(0, preg_match("/(href|value)=''/", $html), 'A legacy url:: address printed an empty link: '.$html);
		self::assertStringContainsString('news.php', $html);
	}

	public function testAnOldStyleLegacyLinkAddressCannotAddMarkup()
	{
		$restore = $this->withCorePrefs(array('old_np' => 1));

		try
		{
			$html = e107::getParser()->parseTemplate("{NEXTPREV=2,1,0,url::news/list/items::page=[FROM]' autofocus onfocus=alert(1) x='}", true);
		}
		finally
		{
			$restore();
		}

		self::assertStringNotContainsString("' autofocus", $html, 'An old-style link address escaped its attribute: '.$html);
	}

	public function testTheLegacyPagerClosesItsWrapper()
	{
		$html = $this->pager('{NEXTPREV=30,10,0,page.php?from=[FROM]}');

		self::assertStringContainsString("<span class='form-group form-inline'>", $html, 'The legacy pager did not render its wrapper: '.$html);
		self::assertSame(substr_count($html, '<span'), substr_count($html, '</span>'), 'The legacy pager left a span open: '.$html);
	}

	/**
	 * @return array
	 */
	public function hostilePageTitles()
	{
		return array(
			'markup'           => array('%3Csvg%20onload%3Dalert(1)%3E'),
			'nested shortcode' => array('%7BGLYPH%3A%20type%3Dfa-star%26class%3Dx%2527%253E%253Csvg%2520onload%253Dalert(1)%253E%7D'),
		);
	}

	/**
	 * @dataProvider hostilePageTitles
	 * @param string $title
	 */
	public function testAPageTitleCannotAddMarkup($title)
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=admin&url=x&pagetitle='.$title.'|y}', true);

		self::assertStringNotContainsString('<svg', $html, 'A page title added markup: '.$html);
	}

	public function testAPageTitleDoesNotExpandAPathConstant()
	{
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=admin&url=x&pagetitle=%7Be_SYSTEM%7D|y}', true);

		self::assertStringNotContainsString(e_SYSTEM, $html, 'A page title printed the system folder: '.$html);
	}

	/**
	 * @return array
	 */
	public function bulletsThatAreNotTheThemeImage()
	{
		return array(
			'script handler'  => array('<svg onload=alert(1)>', '<svg'),
			'icon font'       => array("<i class='fa fa-angle-right'></i>", '<i class'),
			'image elsewhere' => array("<img src='https://evil.example/x.png' alt='' />", '<img'),
			'theme image with a handler' => array("<img src='{THEME_ABS}x.png' onerror='alert(1)' />", '<img'),
		);
	}

	/**
	 * @dataProvider bulletsThatAreNotTheThemeImage
	 * @param string $bullet
	 * @param string $markup
	 */
	public function testABulletOtherThanTheThemeImagePrintsAsText($bullet, $markup)
	{
		$bullet = str_replace('{THEME_ABS}', THEME_ABS, $bullet);
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=page&url=x&bullet='.rawurlencode($bullet).'}', true);

		self::assertNotSame('', $html, 'The pagination did not render');
		self::assertStringNotContainsString($markup, $html, 'A bullet printed as markup: '.$html);
	}

	public function testTheThemeBulletImageStillPrints()
	{
		$bullet = "<img src='".THEME_ABS."images/bullet2.gif' alt='' class='icon' /> ";
		$html = e107::getParser()->parseTemplate('{NEXTPREV:total=2&amount=1&current=0&type=page&tmpl=page&url=x&bullet='.rawurlencode($bullet).'}', true);

		self::assertStringContainsString("<img src='".THEME_ABS."images/bullet2.gif' alt='' class='icon' />", $html);
	}

	/**
	 * @return array a pager as admin lists print it and one in the legacy comma form, each on record 10 of 100 at 24 a page
	 */
	public function pagersOnAnOffsetSmallerThanAPage()
	{
		return array(
			'keyed'  => array('{NEXTPREV:total=100&amount=24&current=10&tmpl=admin&url=x.php%3Ffrom%3D[FROM]}'),
			'legacy' => array('{NEXTPREV=100,24,10,x.php?from=[FROM]}'),
		);
	}

	/**
	 * @dataProvider pagersOnAnOffsetSmallerThanAPage
	 * @param string $shortcode
	 */
	public function testPreviousNeverPointsBeforeTheFirstRecord($shortcode)
	{
		$html = $this->pager($shortcode);

		self::assertSame(1, preg_match('/<a class=["\'][^"\']*(?:nextprev-item prev|npbutton)[^>]* href=["\']([^"\']*)/', $html, $previous), 'The pager has no Previous link: '.$html);
		self::assertSame('x.php?from=0', $previous[1]);
	}

	/**
	 * @return array a pager counting records and one counting pages, keyed and legacy, each with a place for where it is, then a place before the first and the first
	 */
	public function pagersBeforeTheirFirstPage()
	{
		return array(
			'keyed, records'  => array('{NEXTPREV:total=100&amount=24&current=%s&tmpl=admin&url=x.php%%3Ffrom%%3D[FROM]}', '-14', '0'),
			'keyed, pages'    => array('{NEXTPREV:total=5&amount=1&type=page&current=%s&tmpl=admin&url=x.php%%3Fp%%3D[FROM]}', '-5', '1'),
			'legacy, records' => array('{NEXTPREV=100,24,%s,x.php?from=[FROM]}', '-14', '0'),
			'legacy, pages'   => array('{NEXTPREV=5,1,p:%s,x.php?p=[FROM]}', '-5', '1'),
		);
	}

	/**
	 * @dataProvider pagersBeforeTheirFirstPage
	 * @param string $shortcode
	 * @param string $before
	 * @param string $first
	 */
	public function testAPagerBeforeItsFirstPageIsTheFirstPagesPager($shortcode, $before, $first)
	{
		$html = $this->pager(sprintf($shortcode, $first));

		self::assertStringContainsString('x.php', $html, 'The pager did not render');
		self::assertSame($html, $this->pager(sprintf($shortcode, $before)));
	}

	/**
	 * @param string $shortcode
	 * @return string the pager, the legacy comma form as a dropdown
	 */
	private function pager($shortcode)
	{
		$restore = $this->withCorePrefs(array('old_np' => 0));

		try
		{
			return e107::getParser()->parseTemplate($shortcode, true);
		}
		finally
		{
			$restore();
		}
	}
}
