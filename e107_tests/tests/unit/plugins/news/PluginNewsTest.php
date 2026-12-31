<?php


class PluginNewsTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;
	use \Test\RenderStyle;


	/**
	 * @see https://github.com/e107inc/e107/issues/4982
	 */
	public function testCategoryListDefaultSef()
	{
		include_once "e107_core/url/news/url.php";
		$eUrlConfig = new core_news_url();
		$output     = $eUrlConfig->create(
			["list", "category"],
			["category_id" => 579773, "name" => "regression"],
			["full" => false, "amp" => "&amp;", "equal" => "=", "encode" => true, "lan" => null]);
		$this->assertEquals("news.php?list.579773.0", $output);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5955
	 */
	public function testNewsGridMenuOffersTheFeaturedParmTheRendererReads()
	{
		$fields = $this->newsGridMenuFields();

		$this->assertArrayHasKey(
			"featured",
			$fields,
			"e_news_tree::render() reads \$parms['featured'], and menu_class::updateParms() "
			. "stores each posted value under its field name verbatim, so the News Grid menu "
			. "field has to be named 'featured' for the setting to reach the renderer."
		);
		$this->assertArrayNotHasKey(
			"feature",
			$fields,
			"Nothing reads \$parms['feature']; a field of that name is saved and never used."
		);

		$this->assertArrayHasKey("count", $fields);
		$this->assertArrayHasKey("titleLimit", $fields);
		$this->assertArrayHasKey("summaryLimit", $fields);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5955
	 */
	public function testNewsGridMenuFeaturedCountSurvivesToTheRenderedGrid()
	{
		$fields = $this->newsGridMenuFields();
		$posted = array("count" => 3, "layout" => "col-md-4");

		$plain = $this->renderNewsGrid(array_intersect_key($posted, $fields));
		$featured = $this->renderNewsGrid(
			array_intersect_key(array_merge($posted, array("featured" => 1)), $fields)
		);

		$this->assertStringNotContainsString("row featured", $plain);
		$this->assertStringContainsString(
			"row featured",
			$featured,
			"menu_class::updateParms() keeps only the keys config('news_grid') declares, so a "
			. "featured count typed into the Menu Manager reaches e_news_tree::render() only "
			. "while the field carries the name the renderer reads."
		);
	}

	public function testNewsFrontCategoryUrl()
	{
		$payload = $this->simulateShowNewsItem();
		$this->testNewsFrontCategoryUrlSef(
			$payload,
			"core",
			"/news.php?list.{$payload['category_id']}.0"
		);
	}

	public function testNewsFrontCategoryUrlCoreSef()
	{
		$payload = $this->simulateShowNewsItem();
		$this->testNewsFrontCategoryUrlSef(
			$payload,
			"core/sef",
			"/news/category/{$payload['category_id']}/{$payload['category_sef']}"
		);
	}

	public function testNewsFrontCategoryUrlCoreSefFull()
	{
		$payload = $this->simulateShowNewsItem();
		$this->testNewsFrontCategoryUrlSef(
			$payload,
			"core/sef_full",
			"/news/category/{$payload['category_sef']}"
		);
	}

	public function testNewsFrontCategoryUrlCoreSefNoid()
	{
		$payload = $this->simulateShowNewsItem();
		$this->testNewsFrontCategoryUrlSef(
			$payload,
			"core/sef_noid",
			"/news/category/{$payload['category_sef']}.html"
		);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5291
	 */
	public function testNewsCategoryUrlFromTheDocumentedId()
	{
		$this->testNewsFrontCategoryUrlSef(array('id' => 7, 'name' => 'seven'), "core", "/news.php?list.7.0");
		$this->testNewsFrontCategoryUrlSef(array('id' => 7, 'page' => '--FROM--'), "core", "/news.php?list.7.--FROM--");
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/4982
	 */
	public function testNewsCategoryUrlOfANewsRowWithNoCategoryIsTheFrontList()
	{
		$this->testNewsFrontCategoryUrlSef(array('news_id' => 12, 'category_id' => null), "core", "/news.php?default.0.0");
	}

	public function testNewsShortCategoryUrlTakesTheCategory()
	{
		$this->testNewsFrontCategoryUrlSef(array('category_id' => 5, 'category_sef' => 'five'), "core", "/news.php?cat.5.0", 'news/list/short');
		$this->testNewsFrontCategoryUrlSef(array('news_id' => 12, 'category_id' => 3), "core", "/news.php?cat.3.0", 'news/list/short');
		$this->testNewsFrontCategoryUrlSef(array('id' => 7, 'page' => '--FROM--'), "core", "/news.php?cat.7.--FROM--", 'news/list/short');
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6156
	 */
	public function testTheDefaultNewsPageDoesNotWarnWhenTheThemeSetsNewsstyle()
	{
		$this->loadPageScript(e_PLUGIN.'news/news.php');

		e107::getCache()->clear("news.php_default_");

		$marker = "news-front-6156-rendered";
		$GLOBALS['NEWSSTYLE'] = $marker . " {NEWSTITLE}";
		$obLevel = ob_get_level();
		$caught  = array();
		set_error_handler(function ($errno, $errstr) use (&$caught)
		{
			$caught[] = $errstr;

			return true;
		}, E_WARNING | E_NOTICE);

		try
		{
			ob_start();
			$news = new news_front();
		}
		finally
		{
			while(ob_get_level() > $obLevel)
			{
				ob_end_clean();
			}
			restore_error_handler();
			unset($GLOBALS['NEWSSTYLE']);
		}

		$property = new \e107\Reflection\ReflectionProperty($news, "text");
		$this->assertStringContainsString(
			$marker,
			$property->getValue($news),
			"The two assertions below mean nothing until the \$NEWSSTYLE render has actually "
			. "run. renderDefaultTemplate() returns early on a cache hit and on a news list "
			. "the visitor cannot see, and an empty set of captured warnings proves nothing "
			. "in either case."
		);

		$this->assertEmpty(
			preg_grep('/sub_action/', $caught),
			"news_front::renderDefaultTemplate() reads \$sub_action on every route it renders, "
			. "so the variable has to be defined before the switch rather than only in the list "
			. "and item arms."
		);
		$this->assertEmpty(
			preg_grep('/category_name/', $caught),
			"A theme that sets \$NEWSSTYLE leaves news_front::\$currentRow empty, and "
			. "news_front::setBreadcrumb() reads category_name out of it either way."
		);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6156
	 */
	public function testTheItemBreadcrumbSurvivesARenderPathThatNeverSetCurrentRow()
	{
		$this->loadPageScript(e_PLUGIN.'news/news.php');

		$news = new news_front();

		$property = new \e107\Reflection\ReflectionProperty($news, "currentRow");
		$property->setValue($news, array());

		$property = new \e107\Reflection\ReflectionProperty($news, "route");
		$property->setValue($news, "news/view/item");

		$caught = array();
		set_error_handler(function ($errno, $errstr) use (&$caught)
		{
			$caught[] = $errstr;

			return true;
		}, E_WARNING | E_NOTICE);

		try
		{
			$method = new \e107\Reflection\ReflectionMethod($news, "setBreadcrumb");
			$method->invoke($news);
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertEmpty(
			preg_grep('/news_title/', $caught),
			"A render path can leave news_front::\$currentRow with no news_title in it: "
			. "renderViewTemplate() on a cache hit assigns whatever the row cache held, which "
			. "is an empty array when that entry is missing. The item breadcrumb has to cope."
		);
	}

	/**
	 * A scalar row of {@see news_front::debug()} is printed as text, and an entity already in it is not encoded again.
	 */
	public function testTheDebugBlockPrintsAScalarRowAsTextOnce()
	{
		$this->loadPageScript(e_PLUGIN.'news/news.php');

		$obLevel = ob_get_level();

		try
		{
			ob_start();
			$news = new news_front();
			ob_clean();

			$property = new \e107\Reflection\ReflectionProperty($news, "debugInfo");
			$property->setValue($news, array('probe' => '<b>AT&amp;T</b>'));

			$news->debug();
			$output = ob_get_contents();
		}
		finally
		{
			while(ob_get_level() > $obLevel)
			{
				ob_end_clean();
			}
		}

		$this->assertStringContainsString('<b>probe:</b></td><td>&lt;b&gt;AT&amp;T&lt;/b&gt;</td>', $output);
	}

	/**
	 * @param $payload  array
	 * @param $sefType  string
	 * @param $expected string
	 * @param $route    string
	 * @return void
	 */
	private function testNewsFrontCategoryUrlSef($payload, $sefType, $expected, $route = 'news/list/category')
	{
		$restore = $this->withUrlConfig(array('news' => $sefType));
		try
		{
			$output = e107::getUrl()->create($route, $payload);
			$this->assertEquals($expected, $output);
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @return array
	 */
	private function newsGridMenuFields()
	{
		require_once e_PLUGIN . "news/e_menu.php";
		$menu = new news_menu();

		return $menu->config("news_grid");
	}

	/**
	 * @param $parms array
	 * @return string
	 */
	private function renderNewsGrid($parms)
	{
		e107::getCache()->clear("nq_news_grid_menu_" . md5(serialize($parms)));

		return $this->make("news")->render_newsgrid($parms);
	}

	/**
	 * @return array
	 */
	private function simulateShowNewsItem()
	{
		$rowCount = e107::getDb()->select("news", "news_id");
		$this->assertGreaterThanOrEqual(
			1,
			$rowCount,
			"This integration test requires at least one news item in the database"
		);
		$rows = e107::getDb()->rows();
		$this->loadPageScript(e_PLUGIN.'news/news.php');
		$news = new news_front();

		$property = new \e107\Reflection\ReflectionProperty($news, "subAction");
		$property->setValue($news, current($rows)["news_id"]);

		$method = new \e107\Reflection\ReflectionMethod($news, "renderViewTemplate");
		try
		{
			$method->invoke($news);
		}
		catch(ReflectionException $e)
		{
			$this->fail("ReflectionException: " . $e->getMessage());
		}

		$property = new \e107\Reflection\ReflectionProperty($news, "currentRow");

		return $property->getValue($news);
	}
}