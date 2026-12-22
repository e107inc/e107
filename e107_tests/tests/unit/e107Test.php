<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2018 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Reflection\ReflectionProperty;

class e107Test extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;

	use \Test\BootedCli;
	use \Test\CorePrefs;
	use \Test\RenderStyle;

	/** @var e107 */
	private $e107;

	/** @var bool whether this test installed the forum plugin for its routes */
	private $forumInstalled = false;

	/** @var string[] files and scratch directories to remove in _after() */
	private $tempFiles = array();

	protected function _before()
	{

		try
		{
			$this->e107 = e107::getInstance();
		}
		catch(Exception $e)
		{
			$this->fail("Couldn't load e107 object");
		}

	}

	/**
	 * Install the forum plugin for the length of one test.
	 *
	 * testUrl() builds its assertions by walking every route in
	 * e107::getAddonConfig('e_url'), so a plugin installed and left behind
	 * silently changes how much that test covers. Three tests here need the
	 * forum's routes; without this they added twelve of them to whatever ran
	 * afterwards, which is half of why the suite's assertion count was never
	 * the same twice.
	 *
	 * @return void
	 */
	private function haveForumRoutes()
	{
		e107::getPlugin()->install('forum');
		$this->forumInstalled = true;
	}

	protected function _after()
	{
		if($this->forumInstalled)
		{
			e107::getPlugin()->uninstall('forum');
			$this->forumInstalled = false;
		}

		foreach($this->tempFiles as $file)
		{
			if(is_dir($file))
			{
				self::removeTree($file);
			}
			elseif(file_exists($file))
			{
				unlink($file);
			}
		}
		$this->tempFiles = array();
		$this->removeScratch();
	}

	public function testInitCore()
	{

		//$res = null;
		include_once(APP_PATH . '/e107_config.php'); // contains $E107_CONFIG = array('site_path' => '000000test');

		$e107_paths = @compact(array_keys($this->e107->overridableDirs()));
		$sql_info = @compact('mySQLserver', 'mySQLuser', 'mySQLpassword', 'mySQLdefaultdb', 'mySQLprefix', 'mySQLport');
		$res = $this->e107->initCore($e107_paths, e_ROOT, $sql_info, varset($E107_CONFIG, array()));

		$this->assertEquals('000000test', $res->site_path);

		$this->assertEquals('/', e_HTTP);

	}

	public function testRenderLayout()
	{

		$opts = array (
			'magicSC'   => array(
				'{---HEADER---}' => '<h3>MY HEADER</h3>',
				'{---FOOTER---}' => '<h3>MY FOOTER</h3>',
			),
			'bodyStart' => '<script>google code</script>'
		);


		// test code insertion.
		$LAYOUT = '<body id="page-top">
			<div class="navbar navbar-inverse navbar-fixed-top" role="navigation">
			      <div class="container">
			        <div class="navbar-header">
			          <button type="button" class="navbar-toggle" data-toggle="collapse" data-target=".navbar-collapse">
			            <span class="sr-only">Toggle navigation</span>
			            <span class="icon-bar"></span>
			            <span class="icon-bar"></span>
			            <span class="icon-bar"></span>
			          </button>
			          <a class="navbar-brand" href="{SITEURL}">{BOOTSTRAP_BRANDING}</a>
			        </div>
			        <div class="navbar-collapse collapse {BOOTSTRAP_NAV_ALIGN}">
			            {NAVIGATION=main}
			            {BOOTSTRAP_USERNAV: placement=top}
			        </div><!--/.navbar-collapse -->
			      </div>
			    </div>

			<!--- Optional custom header template controlled by theme_shortcodes -->
			{---HEADER---}

			<!-- Page Content -->
			{---LAYOUT---}

			<!-- Footer --> 

			{SETSTYLE=default}
			<footer>
				<div class="container">
					<div class="row">

						<div>
							<div class="col-lg-6">
								{MENU=100}
							</div>
							<div class="col-lg-6">
								{MENU=101}
							</div>
						</div>

						<div>
							<div class="col-sm-12 col-lg-4">
								{MENU=102}
							</div>

							<div class="col-sm-12 col-lg-8">
								{MENU=103}
							</div>
						</div>

						<div >
							<div class="col-lg-12">
								{MENU=104}
							</div>
						</div>

						<div>
							<div class="col-lg-6">
								{MENU=105}
								{NAVIGATION=footer}
								{MENU=106}
							</div>
							<div class="col-lg-6 text-right">
								{BOOTSTRAP_USERNAV: placement=bottom&dir=up}
							</div>
						</div>

						<div>
							<div class="col-lg-12">

							</div>
						</div>

						<div>
							<div id="sitedisclaimer" class="col-lg-12 text-center">
								<small >{SITEDISCLAIMER}</small>
							</div>
						</div>

					</div>	 <!-- /row -->
				</div> <!-- /container -->
			</footer>

			{---MODAL---}
			<!--- Optional custom footer template controlled by theme_shortcodes -->
			{---FOOTER---}


			<!-- Javascripts and other information are automatically added below here -->
			</body> <!-- This tag is not necessary and is ignored and replaced. Left here only as a reference -->';


		$result = $this->renderKeepingStyle(function () use ($LAYOUT, $opts)
		{
			e107::renderLayout($LAYOUT, $opts);
		});


		$this->assertStringContainsString('<h3>MY HEADER</h3>', $result);
		$this->assertStringContainsString('<h3>MY FOOTER</h3>', $result);
		$this->assertStringContainsString('<script>google code</script>', $result);
		$this->assertStringNotContainsString('{BOOTSTRAP_BRANDING}', $result);

	//	var_export($result);

	}

			public function testGetSingleton()
			{
				$e107 = $this->e107;

				// test with path.
				$result = $e107::getSingleton('override',  e_HANDLER . 'override_class.php');

				$this->assertNotEmpty($result, 'Override class not loaded');

				$exists = method_exists($result, 'override_check');

				$this->assertTrue($exists, 'Failed to load override class singleton');

				// Test without path.
				$result2 = $e107::getOverride();
				$exists2 = method_exists($result2, 'override_check');
				$this->assertTrue($exists2, 'Failed to load override class singleton');

			}

	public function testGetUserSession()
	{

		$tmp = e107::getUserSession();

		$className = get_class($tmp);

		$res = ($className === 'UserHandler');

		$this->assertTrue($res);

	}

	/**
	 * Test sessions and namespaced sessions.
	 * Make sure data is kept separate.
	 */
	public function testGetSession()
	{

		$e107 = $this->e107;

		// Simple session set/get
		$sess = $e107::getSession();
		$input = 'test-key-result';
		$sess->set('test-key', $input);
		$this->assertSame($input, $sess->get('test-key'));

		// Create Session 2 with namespace. Make sure Session 1 key is not present.
		$sess2 = $e107::getSession('other');
		$this->assertEmpty($sess2->get('test-key'));

		// Make sure Session 2 key is set and not present in Session 1.
		$sess2->set('other-key', true);
		$this->assertEmpty($sess->get('other-key'));
		$this->assertTrue($sess2->get('other-key'));

	}


	public function testGetHybridAuth()
	{

		$object = e107::getHybridAuth();
		$this->assertInstanceOf(Hybridauth\Hybridauth::class, $object);
	}

	public function testLibrary()
	{
		$e107 = $this->e107;

		$expected = array (
			  'js' =>
		  array (
		    0 => '{e_WEB}lib/font-awesome/5/js/all.min.js',
		    1 => '{e_WEB}lib/font-awesome/5/js/v4-shims.min.js',
		  ),
		  'css' =>
		  array (
		    0 => '{e_WEB}lib/font-awesome/5/css/all.min.css',
		    1 => '{e_WEB}lib/font-awesome/5/css/v4-shims.min.css',
		  ),

		);

		$result = $e107::library('files', 'fontawesome5');
		$this->assertSame($expected, $result);


		// -------------------

		// Expecting only the JS portion of the library.
		$expected = array (
		  'js' =>
		  array (
		    0 => '{e_WEB}lib/font-awesome/5/js/all.min.js',
		    1 => '{e_WEB}lib/font-awesome/5/js/v4-shims.min.js',
		  ),
		);

		$result = $e107::library('files', 'fontawesome5', null, ['js']);
		$this->assertSame($expected, $result);

		// -------------------
		$expected = array (
		  'js' =>
		  array (
		    0 => '{e_WEB}lib/bootstrap/5/js/bootstrap.bundle.min.js',
		  ),
		  'css' =>
		  array (
		    0 => '{e_WEB}lib/bootstrap/5/css/bootstrap.min.css',
		  ),

		);

		$result = $e107::library('files', 'bootstrap5');
		$this->assertSame($expected, $result);

	}
	public function testGetUrlConfig()
	{


		$expected =  array (
		    'index' =>
		    array (
		      'alias' => 'contact',
		      'regex' => '^{alias}\\/?$',
		      'sef' => '{alias}',
		      'redirect' => '{e_BASE}contact.php',
		    ),
		  );

		$result = e107::getUrlConfig();
		$this->assertNotEmpty($result['contact']);
		$this->assertSame($expected, $result['contact']);

		// ----

		$expected =  array (
		    'alias' => 'contact',
		    'regex' => '^{alias}\\/?$',
		    'sef' => '{alias}',
		    'redirect' => '{e_BASE}contact.php',
		  );

		$result = e107::getUrlConfig('route');
		$this->assertNotEmpty($result['contact/index']);
		$this->assertSame($expected, $result['contact/index']);

	}

	/**
	 * Run a test against one of the registries {@see e107} keeps preference objects in, then put the registry back as it was.
	 *
	 * @param string $registry _plug_config_arr or _theme_config_arr
	 * @param callable $test
	 * @return void
	 */
	private function withConfigRegistry($registry, $test)
	{
		$property = new ReflectionProperty('e107', $registry);
		$saved = $property->getValue();

		try
		{
			$test();
		}
		finally
		{
			$property->setValue(null, $saved);
		}
	}

	public function configAccessorProvider()
	{
		return array(
			'plugin' => array('getPlugConfig', '_plug_config_arr'),
			'theme'  => array('getThemeConfig', '_theme_config_arr'),
		);
	}

	/**
	 * @dataProvider configAccessorProvider
	 * @param string $accessor
	 * @param string $registry
	 */
	public function testConfigAccessorKeepsMultiRowObjectsApart($accessor, $registry)
	{
		$this->withConfigRegistry($registry, function () use ($accessor)
		{
			$first = e107::$accessor('e107help_a', 'bc', false);
			$second = e107::$accessor('e107help_ab', 'c', false);

			$this::assertNotSame($first, $second, 'two rows need two objects');
			$this::assertSame('e107help_ab', $second->getPluginId());
		});
	}

	public function testGetConfigFindsAPluginsBaseRowUnderItsBareName()
	{
		$this->withConfigRegistry('_plug_config_arr', function ()
		{
			$this::assertSame(e107::getPlugConfig('e107help_a', '', false), e107::getConfig('e107help_a'));
		});
	}

	public function testLoadAdminIcons()
	{

		$e107 = $this->e107;

		$legacyList = array (
		  'E_16_FACEBOOK'              => '<img class=\'icon S16\' src=\'./e107_images/admin_images/facebook_16.png\' alt=\'\' />',
		  'E_16_TWITTER'               => '<img class=\'icon S16\' src=\'./e107_images/admin_images/twitter_16.png\' alt=\'\' />',
		  'E_16_GITHUB'                => '<img class=\'icon S16\' src=\'./e107_images/admin_images/github_16.png\' alt=\'\' />',
		  'E_16_E107'                  => '<img class=\'icon S16\' src=\'./e107_images/e107_icon_16.png\' alt=\'\' />',
		  'E_32_E107'                  => '<img class=\'icon S32\' src=\'./e107_images/e107_icon_32.png\' alt=\'\' />',
		  'E_32_ADMIN'                 => '<i class=\'S32 e-admins-32\'></i>',
		  'E_32_ADPASS'                => '<i class=\'S32 e-adminpass-32\'></i>',
		  'E_32_BANLIST'               => '<i class=\'S32 e-banlist-32\'></i>',
		  'E_32_CACHE'                 => '<i class=\'S32 e-cache-32\'></i> ',
		  'E_32_CREDITS'               => '<i class=\'S32 e-e107_icon-32.png\'></i>',
		  'E_32_CRON'                  => '<i class=\'S32 e-cron-32\'></i> ',
		  'E_32_CUST'                  => '<i class=\'S32 e-custom-32\'></i> ',
		  'E_32_DATAB'                 => '<i class=\'S32 e-database-32\'></i> ',
		  'E_32_DOCS'                  => '<i class=\'S32 e-docs-32\'></i> ',
		  'E_32_EMOTE'                 => '<i class=\'S32 e-emoticons-32\'></i> ',
		  'E_32_FILE'                  => '<i class=\'S32 e-filemanager-32\'></i> ',
		  'E_32_FORUM'                 => '<i class=\'S32 e-forums-32\'></i> ',
		  'E_32_FRONT'                 => '<i class=\'S32 e-frontpage-32\'></i> ',
		  'E_32_IMAGES'                => '<i class=\'S32 e-images-32\'></i> ',
		  'E_32_INSPECT'               => '<i class=\'S32 e-fileinspector-32\'></i> ',
		  'E_32_LINKS'                 => '<i class=\'S32 e-links-32\'></i> ',
		  'E_32_WELCOME'               => '<i class=\'S32 e-welcome-32\'></i> ',
		  'E_32_MAIL'                  => '<i class=\'S32 e-mail-32\'></i> ',
		  'E_32_MAINTAIN'              => '<i class=\'S32 e-maintain-32\'></i> ',
		  'E_32_MENUS'                 => '<i class=\'S32 e-menus-32\'></i> ',
		  'E_32_META'                  => '<i class=\'S32 e-meta-32\'></i> ',
		  'E_32_NEWS'                  => '<i class=\'S32 e-news-32\'></i> ',
		  'E_32_NEWSFEED'              => '<i class=\'S32 e-newsfeeds-32\'></i> ',
		  'E_32_NOTIFY'                => '<i class=\'S32 e-notify-32\'></i> ',
		  'E_32_PHP'                   => '<i class=\'S32 e-phpinfo-32\'></i> ',
		  'E_32_POLLS'                 => '<i class=\'S32 e-polls-32\'></i> ',
		  'E_32_PREFS'                 => '<i class=\'S32 e-prefs-32\'></i> ',
		  'E_32_SEARCH'                => '<i class=\'S32 e-search-32\'></i> ',
		  'E_32_UPLOADS'               => '<i class=\'S32 e-uploads-32\'></i> ',
		  'E_32_EURL'                  => '<i class=\'S32 e-eurl-32\'></i> ',
		  'E_32_USER'                  => '<i class=\'S32 e-users-32\'></i> ',
		  'E_32_USER_EXTENDED'         => '<i class=\'S32 e-extended-32\'></i> ',
		  'E_32_USERCLASS'             => '<i class=\'S32 e-userclass-32\'></i> ',
		  'E_32_LANGUAGE'              => '<i class=\'S32 e-language-32\'></i> ',
		  'E_32_PLUGIN'                => '<i class=\'S32 e-plugins-32\'></i> ',
		  'E_32_PLUGMANAGER'           => '<i class=\'S32 e-plugmanager-32\'></i> ',
		  'E_32_MAIN'                  => '<i class=\'S32 e-main-32\'></i> ',
		  'E_32_THEMEMANAGER'          => '<i class=\'S32 e-themes-32\'></i> ',
		  'E_32_COMMENT'               => '<i class=\'S32 e-comments-32\'></i> ',
		  'E_32_ADMINLOG'              => '<i class=\'S32 e-adminlogs-32\'></i> ',
		  'E_32_LOGOUT'                => '<i class=\'S32 e-logout-32\'></i> ',
		  'E_32_MANAGE'                => '<i class=\'S32 e-manage-32\'></i> ',
		  'E_32_CREATE'                => '<i class=\'S32 e-add-32\'></i> ',
		  'E_32_SETTINGS'              => '<i class=\'S32 e-settings-32\'></i> ',
		  'E_32_SYSINFO'               => '<i class=\'S32 e-sysinfo-32\'></i> ',
		  'E_32_CAT_SETT'              => '<i class=\'S32 e-cat_settings-32\'></i> ',
		  'E_32_CAT_USER'              => '<i class=\'S32 e-cat_users-32\'></i> ',
		  'E_32_CAT_CONT'              => '<i class=\'S32 e-cat_content-32\'></i> ',
		  'E_32_CAT_FILE'              => '<i class=\'S32 e-cat_files-32\'></i> ',
		  'E_32_CAT_TOOL'              => '<i class=\'S32 e-cat_tools-32\'></i> ',
		  'E_32_CAT_PLUG'              => '<i class=\'S32 e-cat_plugins-32\'></i> ',
		  'E_32_CAT_MANAGE'            => '<i class=\'S32 e-manage-32\'></i> ',
		  'E_32_CAT_MISC'              => '<i class=\'S32 e-settings-32\'></i> ',
		  'E_32_CAT_ABOUT'             => '<i class=\'S32 e-info-32\'></i> ',
		  'E_32_NAV_MAIN'              => '<i class=\'S32 e-main-32\'></i> ',
		  'E_32_NAV_DOCS'              => '<i class=\'S32 e-docs-32\'></i> ',
		  'E_32_NAV_LEAV'              => '<i class=\'S32 e-leave-32\'></i> ',
		  'E_32_NAV_LGOT'              => '<i class=\'S32 e-logout-32\'></i> ',
		  'E_32_NAV_ARROW'             => '<i class=\'S32 e-arrow-32\'></i> ',
		  'E_32_NAV_ARROW_OVER'        => '<i class=\'S32 e-arrow_over-32\'></i> ',
		  'E_16_ADMIN'                 => '<i class=\'S16 e-admins-16\'></i>',
		  'E_16_ADPASS'                => '<i class=\'S16 e-adminpass-16\'></i>',
		  'E_16_BANLIST'               => '<i class=\'S16 e-banlist-16\'></i>',
		  'E_16_CACHE'                 => '<i class=\'S16 e-cache-16\'></i>',
		  'E_16_COMMENT'               => '<i class=\'S16 e-comments-16\'></i>',
		  'E_16_CREDITS'               => '<i class=\'S16 e-e107_icon-16\'></i>',
		  'E_16_CRON'                  => '<i class=\'S16 e-cron-16\'></i>',
		  'E_16_CUST'                  => '<i class=\'S16 e-custom-16\'></i>',
		  'E_16_CUSTOMFIELD'           => '<i class=\'S16 e-custom_field-16\'></i>',
		  'E_16_DATAB'                 => '<i class=\'S16 e-database-16\'></i>',
		  'E_16_DOCS'                  => '<i class=\'S16 e-docs-16\'></i>',
		  'E_16_EMOTE'                 => '<i class=\'S16 e-emoticons-16\'></i>',
		  'E_16_FILE'                  => '<i class=\'S16 e-filemanager-16\'></i>',
		  'E_16_FORUM'                 => '<i class=\'S16 e-forums-16\'></i>',
		  'E_16_FRONT'                 => '<i class=\'S16 e-frontpage-16\'></i>',
		  'E_16_IMAGES'                => '<i class=\'S16 e-images-16\'></i>',
		  'E_16_INSPECT'               => '<i class=\'S16 e-fileinspector-16\'></i>',
		  'E_16_LINKS'                 => '<i class=\'S16 e-links-16\'></i>',
		  'E_16_WELCOME'               => '<i class=\'S16 e-welcome-16\'></i>',
		  'E_16_MAIL'                  => '<i class=\'S16 e-mail-16\'></i>',
		  'E_16_MAINTAIN'              => '<i class=\'S16 e-maintain-16\'></i>',
		  'E_16_MENUS'                 => '<i class=\'icon S16 e-menus-16\'></i>',
		  'E_16_META'                  => '<i class=\'icon S16 e-meta-16\'></i>',
		  'E_16_NEWS'                  => '<i class=\'icon S16 e-news-16\'></i>',
		  'E_16_NEWSFEED'              => '<i class=\'S16 e-newsfeeds-16\'></i>',
		  'E_16_NOTIFY'                => '<i class=\'S16 e-notify-16\'></i>',
		  'E_16_PHP'                   => '<i class=\'S16 e-phpinfo-16\'></i>',
		  'E_16_POLLS'                 => '<i class=\'S16 e-polls-16\'></i>',
		  'E_16_PREFS'                 => '<i class=\'S16 e-prefs-16\'></i>',
		  'E_16_SEARCH'                => '<i class=\'S16 e-search-16\'></i>',
		  'E_16_UPLOADS'               => '<i class=\'S16 e-uploads-16\'></i>',
		  'E_16_EURL'                  => '<i class=\'S16 e-eurl-16\'></i>',
		  'E_16_USER'                  => '<i class=\'S16 e-users-16\'></i>',
		  'E_16_USER_EXTENDED'         => '<i class=\'S16 e-extended-16\'></i>',
		  'E_16_USERCLASS'             => '<i class=\'S16 e-userclass-16\'></i>',
		  'E_16_LANGUAGE'              => '<i class=\'S16 e-language-16\'></i>',
		  'E_16_PLUGIN'                => '<i class=\'S16 e-plugins-16\'></i>',
		  'E_16_PLUGMANAGER'           => '<i class=\'S16 e-plugmanager-16\'></i>',
		  'E_16_THEMEMANAGER'          => '<i class=\'S16 e-themes-16\'></i>',
		  'E_16_ADMINLOG'              => '<i class=\'S16 e-adminlogs-16\'></i>',
		  'E_16_MANAGE'                => '<i class=\'S16 e-manage-16\'></i>',
		  'E_16_CREATE'                => '<i class=\'S16 e-add-16\'></i>',
		  'E_16_SETTINGS'              => '<i class=\'S16 e-settings-16\'></i>',
		  'E_16_SYSINFO'               => '<i class=\'S16 e-sysinfo-16\'></i>',
		  'E_16_FAILEDLOGIN'           => '<i class=\'S16 e-failedlogin-16\'></i>',
		  'E_32_TRUE'                  => '<i class=\'S32 e-true-32\'></i>',
		  'ADMIN_CHILD_ICON'           => '<img src="/e107_images/generic/branchbottom.gif" class="treeprefix level-x icon" alt="" />',
		  'ADMIN_FILTER_ICON'          => '<i class=\'fa fa-filter\'></i>',
		  'ADMIN_TRUE_ICON'            => '<span class=\'text-success admin-true-icon\'>&#10004;</span>',
		  'ADMIN_FALSE_ICON'           => '<span class=\'text-danger admin-false-icon\'>&#10799;</span>',
		  'ADMIN_WARNING_ICON'         => '<i class=\'fa fa-warning text-warning\'></i>',
		  'ADMIN_GRID_ICON'            => '<i class=\'fa fa-th\'></i>',
		  'ADMIN_LIST_ICON'            => '<i class=\'fas fa-list\'></i>',
		  'ADMIN_EDIT_ICON'            => '<i class=\'S32 e-edit-32\'></i>',
		  'ADMIN_DELETE_ICON'          => '<i class=\'S32 e-delete-32\'></i>',
		  'ADMIN_SORT_ICON'            => '<i class=\'S32 e-sort-32\'></i>',
		  'ADMIN_EXECUTE_ICON'         => '<i class=\'S32 e-execute-32\'></i>',
		  'ADMIN_PAGES_ICON'           => '<i class=\'S32 e-custom-32\'></i>',
		  'ADMIN_ADD_ICON'             => '<i class=\'S32 e-add-32\'></i>',
		  'ADMIN_INFO_ICON'            => '<i class=\'fa fa-question-circle\'></i>',
		  'ADMIN_CONFIGURE_ICON'       => '<i class=\'S32 e-settings-32\'></i>',
		  'ADMIN_VIEW_ICON'            => '<i class=\'S32 e-search-32\'></i>',
		  'ADMIN_URL_ICON'             => '<i class=\'S16 e-forums-16\'></i>',
		  'ADMIN_INSTALLPLUGIN_ICON'   => '<i class=\'S32 e-plugin_install-32\'></i>',
		  'ADMIN_UNINSTALLPLUGIN_ICON' => '<i class=\'S32 e-plugin_uninstall-32\'></i>',
		  'ADMIN_UPGRADEPLUGIN_ICON'   => '<i class=\'S32 e-up-32\'></i>',
		  'ADMIN_REPAIRPLUGIN_ICON'    => '<i class=\'S32 e-configure-32\'></i>',
		  'ADMIN_UP_ICON'              => '<i class=\'S32 e-up-32\'></i>',
		  'ADMIN_DOWN_ICON'            => '<i class=\'S32 e-down-32\'></i>',
		  'ADMIN_EDIT_ICON_PATH'       => '/e107_images/admin_images/edit_32.png',
		  'ADMIN_DELETE_ICON_PATH'     => '/e107_images/admin_images/delete_32.png',
		  'ADMIN_WARNING_ICON_PATH'    => '/e107_images/admin_images/warning_32.png',
		  'E_24_PLUGIN'                => "<i class='S24 e-plugins-24'></i> ",
		  'ADMIN_FALSE_ICON'           => "<span class='text-danger admin-false-icon'>&#10799;</span>"

		);


		$new = $e107::loadAdminIcons();

		foreach($new as $key=>$val)
		{
			if(!isset($legacyList[$key]))
			{
				$this->fail("Remove {$key} FROM admin_icons_template");
			}

			$this->assertSame($legacyList[$key], $val, $key." should equal: ".$legacyList[$key]);
		}

		foreach($legacyList as $key=>$val)
		{
			if(!isset($new[$key]))
			{
				$this->fail("{$key} is missing from admin_icons_template");
			}

		}

		$template2 = $e107::loadAdminIcons();

		$this->assertSame($new, $template2);

		$range = range(1,10);
		foreach($range as $t)
		{
			e107::loadAdminIcons();
			$e107::loadAdminIcons();
		}


	}


	public function testGetCoreTemplate()
	{
		$e107 = $this->e107;
		$templates = scandir(e_CORE . "templates");

		// Load these constants before other tests fail because of what this test does:
		$e107::loadAdminIcons();

		$exclude = array(
			'bbcode_template.php',
			'online_template.php', // FIXME - convert the template to v2.x standards.
			'sitedown_template.php', // FIXME - convert the template to v2.x standards.
		);

		foreach($templates as $file)
		{
			if(strpos($file, '_template.php') === false || in_array($file, $exclude))
			{
				continue;
			}

			$path = str_replace('_template.php', '', $file);

			e107::coreLan($path);

			if($path === 'signup')
			{
				e107::coreLan('user');
			}

			$result = $e107::getCoreTemplate($path);

			$this->assertIsArray($result, $path . "  template was not an array");
			$this->assertNotEmpty($result, $path . " template was empty");

		}

		//$res = null;
		//$this->assertTrue($res);
	}
/*
	private function clearRelatedRegistry($type)
	{
		$registry = e107::getRegistry('_all_');

		$result = [];
		foreach($registry as $reg => $v)
		{
			if(strpos($reg, $type) !== false)
			{
				e107::setRegistry($reg);
				$result[] = $reg;
			}

		}

		sort($result);

		return $result;
	}*/

	public function testGetTemplateOverride()
	{
		// Loads e107_themes/bootstrap3/templates/gallery/gallery_template.php
		$template = e107::getTemplate('gallery', null, null, true, false); // true & false default, loads theme (override true)
		$this->assertEquals("My Gallery", $template['list']['caption']);

		// Duplicate to load registry
		$template2 = e107::getTemplate('gallery', null, null, true, false); // true & false default, loads theme (override true)
		$this->assertEquals("My Gallery", $template2['list']['caption']);

		$this->assertSame($template, $template2);

	}


	public function testGetTemplateOverrideMerge()
	{
		// Loads e107_plugins/gallery/templates/gallery_template.php then overwrites it with e107_themes/bootstrap3/templates/gallery/gallery_template.php
		$template = e107::getTemplate('gallery', null, null, true, true); // theme override is enabled, and theme merge is enabled.
		$this->assertArrayHasKey('merged-example', $template);
		$this->assertEquals("My Gallery", $template['list']['caption']); // ie. from the original
		$this->assertNotEmpty($template['merged-example']);

		// duplicate to load registry
		$template2 = e107::getTemplate('gallery', null, null, true, true); // theme override is enabled, and theme merge is enabled.
		$this->assertArrayHasKey('merged-example', $template2);
		$this->assertEquals("My Gallery", $template2['list']['caption']); // ie. from the original
		$this->assertNotEmpty($template2['merged-example']);

		$this->assertSame($template, $template2);

	}

	public function testGetTemplateMerge()
	{

		// // ie. should be from plugin template, not theme.
		$template = e107::getTemplate('gallery', null, null, false, true); // theme override is disabled, theme merge is enabled.
		$this->assertEquals("Gallery", $template['list']['caption']);
		$this->assertArrayNotHasKey('merged-example', $template);

		// duplicate to load registry.
		$template2 = e107::getTemplate('gallery', null, null, false, true); // theme override is disabled, theme merge is enabled.
		$this->assertEquals("Gallery", $template2['list']['caption']);
		$this->assertArrayNotHasKey('merged-example', $template2);

		$this->assertSame($template, $template2);

	}

	/**
	 * This test checks getTemplate() with no merging or override.
	 */
	public function testGetTemplate()
	{
		// Loads e107_plugins/gallery/templates/gallery_template.php
		$template = e107::getTemplate('gallery', null, null, false, false); // theme override is disabled.
		$this->assertEquals("Gallery", $template['list']['caption']);

		// Duplicate to load registry.
		$template2 = e107::getTemplate('gallery', null, null, false, false); // theme override is disabled.
		$this->assertEquals("Gallery", $template2['list']['caption']);

		$this->assertSame($template, $template2);
	}

	public function testPlugLan()
	{

		$e107 = $this->e107;

		$tests = array(
					// plug, param 1, param 2, expected
			0   => array('banner', '', false, 'e107_plugins/banner/languages/English_front.php'),
			1   => array('forum', 'front', true, 'e107_plugins/forum/languages/English/English_front.php'),
			2   => array('gallery', true, true, 'e107_plugins/gallery/languages/English/English_admin.php'),
			3   => array('forum', 'menu', true, 'e107_plugins/forum/languages/English/English_menu.php'),
			4   => array('banner', true, false, 'e107_plugins/banner/languages/English_admin.php'),
			5   => array('chatbox_menu', e_LANGUAGE, false, 'e107_plugins/chatbox_menu/languages/English/English.php'),
			6   => array('comment_menu', null, false, 'e107_plugins/comment_menu/languages/English.php'),
			7   => array('poll', null, false, 'e107_plugins/poll/languages/English.php'),
			8   => array('poll', null, false, 'e107_plugins/poll/languages/English.php'),
		);

		foreach($tests as $plug=>$var)
		{
			$result = $e107::plugLan($var[0], $var[1], $var[2], true);
			if(!isset($var[3]))
			{
				echo $result."\n";
				continue;
			}

			$this->assertStringContainsString($var[3], $result);
			$e107::plugLan($var[0], $var[1], $var[2]);
		}
/*
		$registry = $e107::getRegistry('_all_');

		foreach($registry as $k=>$v)
		{
			if(strpos($k, 'core/e107/pluglan/') !== false)
			{
				echo $k."\n";

			}


		}*/

	}

	function testDetectRoute()
	{
		$this->haveForumRoutes();

		$tests = array(
			0 => array(
				'plugin'    => 'forum',
				'uri'       => '/e107_plugins/forum/forum.php?f=rules',
				'expected'  => 'forum/rules',
			),
			1 => array(
				'plugin'    => 'forum',
				'uri'       => '/e107_plugins/forum/forum_viewforum.php?id=543123',
				'expected'  => 'forum/forum',
			),

		);

		foreach($tests as $index => $var)
		{
			$result = e107::detectRoute($var['plugin'], $var['uri']);
			if(empty($var['expected']))
			{
				echo $result."\n";
				continue;
			}

			$this->assertSame($var['expected'], $result);
		}

		e107::getPlugin()->uninstall('forum');

	}

	private function generateRows($var, $plugin)
	{

		preg_match_all('#\{([a-z_]*)\}#', $var['sef'], $matches);


		$variables = array('-one-', '-two-', '-three-');
		$ret = [];

		if(!empty($matches[1]))
		{


			$c = 0;
			foreach($matches[1] as $v)
			{
				if($v === 'alias' && !empty($var['alias']))
				{
					$ret['alias'] = $var['alias'];
				}
				else
				{
					$ret[$v] = $variables[$c];
					$c++;
				}

			}

		}

		/*else
		{
			echo "\n".$plugin.' had no matches for: '.varset($var['sef'])."\n";
		}*/

		return $ret;

	}

	private function generateExpected($string, $rows)
	{

		$search = array('&');;
		$replace = array('&amp;');

		foreach($rows as $k => $v)
		{
			$search[] = '{' . $k . '}';
			$replace[] = $v;

		}

		return SITEURL . str_replace($search, $replace, $string);

	}

	public function testCanonical()
	{
		$e107 = $this->e107;
		$e107::canonical('_RESET_');
		$e107::canonical('news');

		$result = $e107::canonical();
		$this->assertSame("https://localhost/e107/news", $result);

	}

	/**
	 * @dataProvider canonicalSiteUrlProvider
	 */
	public function testCanonicalSwapsInTheSiteUrlOnlyWhenItNamesAHost($siteurl, $expected)
	{
		$restore = $this->withCorePrefs(array('siteurl' => $siteurl));

		try
		{
			e107::canonical('_RESET_');
			e107::canonical('news');

			self::assertSame($expected, e107::canonical());
		}
		finally
		{
			e107::canonical('_RESET_');
			$restore();
		}
	}

	/**
	 * @dataProvider canonicalSiteUrlProvider
	 */
	public function testThePrimarySiteUrlIsWhatCanonicalSwapsIn($siteurl, $expected)
	{
		$restore = $this->withCorePrefs(array('siteurl' => $siteurl));

		try
		{
			self::assertSame($expected, e107::primarySiteUrl().'news');
		}
		finally
		{
			$restore();
		}
	}

	public function canonicalSiteUrlProvider()
	{
		return array(
			'the path the installer writes' => array('/e107/', 'https://localhost/e107/news'),
			'a bare slash'                  => array('/', 'https://localhost/e107/news'),
			'nothing at all'                => array('', 'https://localhost/e107/news'),
			'a primary host to point at'    => array('https://primary.example/e107/', 'https://primary.example/e107/news'),
		);
	}

	/**
	 * @dataProvider basePathStrips
	 * @param string $path
	 * @param string $basePath
	 * @param string $expected
	 */
	public function testStripBasePathTakesTheBasePathOffTheStartOnly($path, $basePath, $expected)
	{
		self::assertSame($expected, e107::stripBasePath($path, $basePath));
	}

	/**
	 * @return array[] what {@see e107Test::testStripBasePathTakesTheBasePathOffTheStartOnly()} takes
	 */
	public function basePathStrips()
	{
		return array(
			'the root off an address'            => array('/download/', '/', 'download/'),
			'the root, a path that lacks it'     => array('{e_PLUGIN}newsfeed/newsfeed.php', '/', '{e_PLUGIN}newsfeed/newsfeed.php'),
			'a folder off an address'            => array('/e107/download/', '/e107/', 'download/'),
			'a folder named again further in'    => array('/e107/news/e107/', '/e107/', 'news/e107/'),
			'a folder, an address outside it'    => array('/other/download/', '/e107/', '/other/download/'),
			'the root off itself'                => array('/', '/', ''),
			'an empty base path'                 => array('download/', '', 'download/'),
		);
	}


	public function testUrl()
	{

		$obj = $this->e107;

		// Test FULL url option on Legacy url with new options['mode']
		$tests = array(
			0 => array(
				'plugin'     => 'news/view/item',
				'key'        => array('news_id' => 1, 'news_sef' => 'my-news-item', 'category_sef' => 'my-category'),
				'row'        => array(),
				'options'    => ['mode' => 'full'],
			),
			1 => array(
				'plugin'     => 'news/view/item',
				'key'        => array('news_id' => 1, 'news_sef' => 'my-news-item', 'category_sef' => 'my-category'),
				'row'        => 'full=1&encode=0',
				'options'    => ['mode' => 'full'],
			),
			2 => array(
				'plugin'     => 'news/view/item',
				'key'        => array('news_id' => 1, 'news_sef' => 'my-news-item', 'category_sef' => 'my-category'),
				'row'        => '',
				'options'    => ['mode' => 'full'],
			),
			3 => array(
				'plugin'     => 'news/view/item',
				'key'        => array('news_id' => 1, 'news_sef' => 'my-news-item', 'category_sef' => 'my-category'),
				'row'        => null,
				'options'    => ['mode' => 'full'],
			),

		);
		foreach($tests as $v)
		{
			$result = $obj::url($v['plugin'], $v['key'], $v['row'], $v['options']);
			$this->assertStringContainsString('http', $result);
		}

		$tests = array();

		$all = e107::getAddonConfig('e_url');
		foreach($all as $plugin => $var)
		{
			if($plugin === 'gallery' || $plugin === 'rss_menu' || $plugin === 'vstore') // fixme - sef may be enabled or disabled each time tests are run
			{
				continue;
			}

			foreach($var as $key => $value)
			{
				$rows = $this->generateRows($value, $plugin);
				$tests[] = array(
					'plugin'     => $plugin,
					'key'        => $key,
					'row'        => $rows,
					'options'    => ['mode' => 'full'],
					'_expected_' => $this->generateExpected($value['sef'], $rows),

				);
			}

		}


		foreach($tests as $index => $var)
		{
			if(empty($var['plugin']))
			{
				continue;
			}

			$result = $obj::url($var['plugin'], $var['key'], $var['row'], $var['options']);

			if(empty($var['_expected_']))
			{
				echo $result . "\n";
				continue;
			}
			self::assertEquals($var['_expected_'], $result, 'Failed on test #'.$index);
			//	$this->assertEquals("https://localhost/e107/news", $result);
		}


	}

	/**
	 *        /*
	 * e107::getUrl()->create('page/book/index', $row,'allow=chapter_id,chapter_sef,book_sef') ;
	 * e107::getUrl()->create('user/profile/view', $this->news_item)
	 * e107::getUrl()->create('user/profile/view', array('name' => $this->var['user_name'], 'id' => $this->var['user_id']));
	 * e107::getUrl()->create('page/chapter/index', $row,'allow=chapter_id,chapter_sef,book_sef') ;
	 * e107::getUrl()->create('user/myprofile/edit');
	 * e107::getUrl()->create('gallery/index/list', $this->var);
	 * e107::getUrl()->create('news/view/item', $row, array('full' => 1));
	 * e107::getUrl()->create('news/list/all'),
	 * e107::getUrl()->create('page/view/index',$row),
	 * e107::getUrl()->create('page/chapter/index', $sef),
	 * ($sef = $row;
	 * $sef['chapter_sef'] = $this->getSef($row['chapter_id']);
	 * $sef['book_sef']    = $this->getSef($row['chapter_parent']);)
	 *
	 * e107::getUrl()->create('news/list/tag', array('tag' => $word));
	 * $LINKTOFORUM = e107::getUrl()->create('forum/forum/view', array('id' => $row['thread_forum_id'])); //$e107->url->getUrl('forum', 'forum', "func=view&id={$row['thread_forum_id']}");
	 * e107::getUrl()->create('search');
	 */
	public function testUrlLegacy()
	{
		$restore = $this->withUrlConfig(array(
			'news'    => 'core/sef_full',
			'page'    => 'core/sef_chapters',
			'search'  => 'core/rewrite',
			'system'  => 'core/rewrite',
			'user'    => 'core/rewrite',
		));

		try
		{
			$this->assertLegacyUrls();
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * Builds each legacy route both ways under the 'Friendly' configuration {@see e107Test::testUrlLegacy()} sets.
	 */
	private function assertLegacyUrls()
	{
		$legacyTests = array(

			0 => array(
				'route'      => 'news/view/item',
				'row'        => array('news_id' => 1, 'news_sef' => 'my-news-item', 'category_sef' => 'my-category'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/news/my-category/my-news-item'
			),
			1 => array(
				'route'      => 'news/view/item',
				'row'        => array('id' => 1, 'name' => 'my-news-item', 'category' => 'my-category'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/news/my-category/my-news-item'
			),
			2 => array(
				'route'      => 'news/list/short',
				'row'        => array('id' => 1, 'name' => 'my-news-item', 'category' => 'my-category'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/news/short/my-news-item'
			),
			3 => array(
				'route'      => 'news/list/tag',
				'row'        => array('tag' => 'myword'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/news/tag/myword'
			),
			4 => array(
				'route'      => 'search',
				'row'        => '',
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/search'
			),
			5 => array(
				'route'      => 'user/profile/view',
				'row'        => array('user_id' => 3, 'user_name' => 'john'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/user/john'
			),
			6 => array(
				'route'      => 'page/book/index',
				'row'        => array('chapter_id' => 2, 'chapter_sef' => 'my-book'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/page/my-book'
			),
			7 => array(
				'route'      => 'page/chapter/index',
				'row'        => array('chapter_id' => 2, 'chapter_sef' => 'my-chapter', 'book_sef' => 'my-book'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/page/my-book/my-chapter'
			),
			8 => array(
				'route'      => 'page/view',
				'row'        => array('page_id' => 3, 'page_sef' => 'my-page', 'chapter_id' => 2, 'chapter_sef' => 'my-chapter', 'book_sef' => 'my-book'),
				'options'    => 'full=1',
				'_expected_' => 'https://localhost/e107/page/my-book/my-chapter/my-page'
			),


			// todo add more.
		);

		$e107 = $this->e107;

		foreach($legacyTests as $index => $var)
		{
			if(empty($var['route']))
			{
				continue;
			}

			$result = $e107::url($var['route'], $var['row'], $var['options']);
			$lresult = e107::getUrl()->create($var['route'], $var['row'], $var['options']);

			if(empty($var['_expected_']))
			{
				echo $result . "\n";
				echo $lresult . "\n\n";
				continue;
			}

			$this->assertEquals($result, $lresult, "Legacy Test #" . $index . " -- e107::getUrl()->create('" . $var['route'] . "') didn't match e107::url('" . $var['route'] . "')");
			$this->assertEquals($var['_expected_'], $result, 'Legacy URL index #' . $index . ' failed');


		}
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/4054
	 */
	public function testUrlOptionQueryHasCompliantAmpersand()
	{

		$e107 = $this->e107;
		$this->haveForumRoutes();
		$url = $e107::url('forum', 'topic', [], array(
			'query' => array(
				'f'  => 'post',
				'id' => 123
			),
		));
		$this->assertEquals(
			e_PLUGIN_ABS . 'forum/forum_viewtopic.php?f=post&amp;id=123',
			$url, "Generated href does not match expectation"
		);

	}

	public function testUrlOptionQueryUrlEncoded()
	{

		$e107 = $this->e107;
		$this->haveForumRoutes();
		$url = $e107::url('forum', 'post', [], array(
			'query' => array(
				"didn't" => '<tag attr="such wow"></tag>',
				'did'    => 'much doge',
			),
		));
		$this->assertEquals(
			e_HTTP .
			'forum/post/?didn%27t=%3Ctag%20attr%3D%22such%20wow%22%3E%3C/tag%3E&amp;did=much%20doge',
			$url, "Generated href query string did not have expected URL encoding"
		);

	}

	public function testUrlEscapesHtmlSpecialChars()
	{

		$e107 = $this->e107;
		$this->haveForumRoutes();
		$url = $e107::url('forum', 'forum', [
			'forum_sef' => '<>',
		], array(
			'fragment' => 'Arts & Crafts <tag attr="can\'t inject here"></tag>'
		));
		$this->assertEquals(
			e_HTTP .
			'forum/&lt;&gt;/#Arts &amp; Crafts &lt;tag attr=&quot;can&#039;t inject here&quot;&gt;&lt;/tag&gt;',
			$url, "Generated href did not prevent HTML tag injection as expected"
		);

	}

	public function testMinify()
	{

		$text = "something ; other or ; else";
		$expected = "something;other or;else";

		$result = e107::minify($text);

		$this->assertEquals($expected, $result);

	}

	public function testWysiwyg()
	{
		// Simulate editors being installed.
		$editors = array (
		  'tinymce4' => 'TinyMce4',
		  'simplemde' => 'SimpleMDE',
		);

		$restorePrefs = $this->withCorePrefs(array('wysiwyg' => true, 'wysiwyg_list' => $editors));

		try
		{
			global $_E107;
			$_E107['phpunit'] = true; // make sure pref is re-loaded.
		//	$tinyMceInstalled = e107::isInstalled('tinymce4');

			$tests = array(
				//input     => expected
				'default'   => 'tinymce4',
				'bbcode'    => 'bbcode',
				'tinymce4'  => 'tinymce4',
				'simplemde' => 'simplemde',
				'nonexist'  => 'tinymce4',
			);

			foreach($tests as $input => $expected)
			{
				e107::wysiwyg($input);     // set the wysiwyg editor.
				$result = e107::wysiwyg(null, true);  // get the name of the editor.
				$this->assertSame($expected, $result, "Input: " . $input);
			}


			e107::getConfig()->setPref('wysiwyg', false);  // wysiwyg is disabled.
			e107::wysiwyg('default');    // set as default.
			$result = e107::wysiwyg(null, true);   // get the editor value.
			$expected = 'bbcode';
			$this->assertSame($expected, $result);
		}
		finally
		{
			$restorePrefs();
		}
	}


	public function testBase64DecodeOnAjaxURL()
	{

		$query = "mode=main&iframe=1&action=info&src=aWQ9ODgzJnVybD1odHRwcyUzQSUyRiUyRmUxMDcub3JnJTJGZTEwN19wbHVnaW5zJTJGYWRkb25zJTJGYWRkb25zLnBocCUzRmlkJTNEODgzJTI2YW1wJTNCbW9kYWwlM0QxJm1vZGU9YWRkb24mcHJpY2U9";

		$result = base64_decode($query, true);

		$this->assertFalse($result); // correct result is 'false'.
	}


	public function testInAdminDir()
	{
		$tests = array(
			0  => array('path' => 'thumb.php', 'plugdir' => false, 'expected' => false),
			1  => array('path' => 'index.php', 'plugdir' => false, 'expected' => false),
			2  => array('path' => 'e107_admin/prefs.php', 'plugdir' => false, 'expected' => true),
			3  => array('path' => 'e107_admin/menus.php', 'plugdir' => false, 'expected' => true),
			4  => array('path' => 'e107_plugins/forum/forum.php', 'plugdir' => true, 'expected' => false),
			5  => array('path' => 'e107_plugins/vstore/admin_config.php', 'plugdir' => true, 'expected' => true),
			6  => array('path' => 'e107_plugins/login_menu/config.php', 'plugdir' => true, 'expected' => true),
			7  => array('path' => 'e107_plugins/myplugin/prefs.php', 'plugdir' => true, 'expected' => true),
			8  => array('path' => 'e107_plugins/dtree_menu/dtree_config.php', 'plugdir' => true, 'expected' => true),
			9  => array('path' => 'e107_plugins/myplugin/admin/something.php', 'plugdir' => true, 'expected' => true),
			10 => array('path' => 'e107_plugins/myplugin/bla_admin.php', 'plugdir' => true, 'expected' => true),
			11 => array('path' => 'e107_plugins/myplugin/admin_xxx.php', 'plugdir' => true, 'expected' => true),
		);

		foreach($tests as $index => $var)
		{
			$curPage = basename($var['path']);
			$result = $this->e107->inAdminDir($var['path'], $curPage, $var['plugdir']);
			$this->assertSame($var['expected'], $result, "Failed on index #" . $index);
		}

		// Test legacy override.
		$GLOBALS['eplug_admin'] = true;
		$result = $this->e107->inAdminDir('myplugin.php', 'myplugin.php', true);
		$this->assertTrue($result, "Legacy Override Failed");

		// Test legacy off.
		$GLOBALS['eplug_admin'] = false;
		$result = $this->e107->inAdminDir('myplugin.php', 'myplugin.php', true);
		$this->assertFalse($result);
	}

			public function testSet_request()
			{
				$tests = array(
					'mode=main&action=create'                       => 'mode=main&amp;action=create',
					'[debug=counts!]mode=pref_editor&type=vstore'   => 'mode=pref_editor&amp;type=vstore',
					'searchquery=šýá&mode=main'                     => 'searchquery=šýá&amp;mode=main',
					'mode=main&action=custom&other[key]=1'         => 'mode=main&amp;action=custom&amp;other[key]=1',
					'mode=main&from=%7B%257bx%257Dy%7d'            => 'mode=main&amp;from=xy',
					'mode=main&from=%7%257DBx%7%257dDy'            => 'mode=main&amp;from=7Bx7Dy',
				);

				foreach($tests as $input => $expected)
				{
					$result = $this->e107->set_request(true, $input);
					$this->assertSame($expected, $result);
				}


			}
	public function testIsInstalled()
	{

		$obj = $this->e107;

		$result = $obj::isInstalled('user');

		$this->assertTrue($result);

		$result = $obj::isInstalled('news');

		$this->assertTrue($result);
	}


	public function testIsCompatible()
	{
		// version => expected
		$testPlugin = array (
			'1'     => false, // assumed incompatible.
			'1.2.3' => false,
			'1.2'   => false,
			'2'     => true, // assumed to work with all versions from 2+
			'2.0'   => true,  // assumed to work with all versions from 2+
			'2.3'   => true,  // assumed to work with all versions from 2.3 onward.
			'2.1.0' => true,
			'2.2.0' => true,
			'2.3.0' => true,
			'2.3.1' => true,
			'1.7b'  => false,
			'2.9'   => false,
			'2.9.2' => false,
			'3'     => false,
		);

		$e107 = $this->e107;

		foreach($testPlugin as $input=>$expected)
		{
			$result = $e107::isCompatible($input, 'plugin');
			$this->assertSame($expected, $result);
		}

		$testTheme = array (
			'1'     => true, // assumed incompatible.
			'1.2.3' => true,
			'1.2'   => true,
			'2'     => true, // assumed to work with all versions from 2+
			'2.0'   => true,  // assumed to work with all versions from 2+
			'2.3'   => true,  // assumed to work with all versions from 2.3 onward.
			'2.1.0' => true,
			'2.2.0' => true,
			'2.3.0' => true,
			'2.3.1' => true,
			'1.7b'  => true,
			'2.9'   => false,
			'2.9.2' => false,
			'3'     => false,
		);

		foreach($testTheme as $input=>$expected)
		{
			$result = $e107::isCompatible($input, 'theme');
			$this->assertSame($expected, $result);
		//	$ret[$input] = $result;
		}


	}

	/**
	 * A translated file that lacks a phrase gets it from its English counterpart, and keeps its own.
	 */
	public function testIncludeLanFillsAPhraseTheTranslationLacksFromEnglish()
	{
		$root = $this->makeScratchDir('6846_fill').'e107_plugins/testplugin/languages';
		$this->writeScratchFile($root.'/English/English_front.php',
			"<?php\ndefine('TEST_6846_SHARED', 'Shared');\ndefine('TEST_6846_ENGLISH_ONLY', 'English Only');\n");
		$spanish = $root.'/Spanish/Spanish_front.php';
		$this->writeScratchFile($spanish, "<?php\ndefine('TEST_6846_SHARED', 'Compartido');\n");

		self::assertSame(1, e107::includeLan($spanish));
		self::assertSame('Compartido', constant('TEST_6846_SHARED'));
		self::assertSame('English Only', constant('TEST_6846_ENGLISH_ONLY'));
	}

	/**
	 * A file the translation does not have at all is replaced by the English one, as before.
	 */
	public function testIncludeLanLoadsTheEnglishFileInPlaceOfAMissingOne()
	{
		$root = $this->makeScratchDir('6846_swap').'e107_languages';
		$this->writeScratchFile($root.'/English/lan_6846.php', "<?php\ndefine('TEST_6846_SWAPPED', 'Swapped');\n");

		self::assertSame(1, e107::includeLan($root.'/Spanish/lan_6846.php'));
		self::assertSame('Swapped', constant('TEST_6846_SWAPPED'));
	}

	/**
	 * With "Load language files only for current language" on, a missing phrase, or every phrase of a missing file, reads as its own name, as it did before PHP 8.
	 */
	public function testIncludeLanWithNoLanguageSubsDefinesAMissingPhraseAsItsName()
	{
		$root = $this->makeScratchDir('6846_names').'e107_languages';
		$this->writeScratchFile($root.'/English/lan_6846.php',
			"<?php\ndefine('TEST_6846_NAMED_SHARED', 'Shared');\ndefine('TEST_6846_NAMED_ENGLISH_ONLY', 'English Only');\n");
		$this->writeScratchFile($root.'/English/lan_6846_absent.php', "<?php\ndefine('TEST_6846_NAMED_ABSENT', 'Absent');\n");
		$spanish = $root.'/Spanish/lan_6846.php';
		$this->writeScratchFile($spanish, "<?php\ndefine('TEST_6846_NAMED_SHARED', 'Compartido');\n");

		$restore = $this->withCorePrefs(array('noLanguageSubs' => 1));

		try
		{
			e107::includeLan($spanish);
			self::assertFalse(e107::includeLan($root.'/Spanish/lan_6846_absent.php'));
		}
		finally
		{
			$restore();
		}

		self::assertSame('Compartido', constant('TEST_6846_NAMED_SHARED'));
		self::assertSame('TEST_6846_NAMED_ENGLISH_ONLY', constant('TEST_6846_NAMED_ENGLISH_ONLY'));
		self::assertSame('TEST_6846_NAMED_ABSENT', constant('TEST_6846_NAMED_ABSENT'));
	}

	/**
	 * A plugin's admin file the admin language lacks is filled from the English one, here with names because noLanguageSubs is on.
	 */
	public function testLoadLanFilesFillsAFileTheLanguageLacks()
	{
		$plugin = e_PLUGIN.'lan6846/';
		$this->writeScratchFile($plugin.'languages/English_admin.php', "<?php\ndefine('TEST_6846_LOADED', 'Loaded');\n");
		$this->tempFiles[] = $plugin;

		$restore = $this->withCorePrefs(array('adminlanguage' => 'Spanish', 'noLanguageSubs' => 1));

		try
		{
			e107::loadLanFiles('lan6846', 'admin');
		}
		finally
		{
			$restore();
		}

		self::assertSame('TEST_6846_LOADED', constant('TEST_6846_LOADED'));
	}

	/**
	 * A file outside any languages folder names no language, so there is no English counterpart to fill it from.
	 */
	public function testIncludeLanLeavesAFileOutsideALanguagesFolderAlone()
	{
		$root = $this->makeScratchDir('6846_outside').'folder';
		$this->writeScratchFile($root.'/English/English_global.php', "<?php\ndefine('TEST_6846_OUTSIDE_ENGLISH_ONLY', 'English Only');\n");
		$spanish = $root.'/Spanish/Spanish_global.php';
		$this->writeScratchFile($spanish, "<?php\ndefine('TEST_6846_OUTSIDE', 'Fuera');\n");

		self::assertSame(1, e107::includeLan($spanish));
		self::assertFalse(defined('TEST_6846_OUTSIDE_ENGLISH_ONLY'));
	}

	public function testWriteFileAtomicWritesTheContentAndLeavesNothingElseBehind()
	{
		$dir = $this->makeScratchDir('atomic');
		$file = $dir . 'entry.cache.php';

		$this->assertTrue(e107::writeFileAtomic($file, 'first'));
		$this->assertSame('first', file_get_contents($file));

		$this->assertTrue(e107::writeFileAtomic($file, 'second'), 'an existing file is replaced');
		$this->assertSame('second', file_get_contents($file));

		$this->assertSame(array('entry.cache.php'), array_values(array_diff(scandir($dir), array('.', '..'))), 'no temporary file survives the write');
	}

	public function testWriteFileAtomicHonoursAnExplicitMode()
	{
		$dir = $this->makeScratchDir('atomic');
		$file = $dir . 'entry.cache.php';

		$this->assertTrue(e107::writeFileAtomic($file, 'x', 0755));
		clearstatcache();
		$this->assertSame('0755', substr(sprintf('%o', fileperms($file)), -4));
	}

	public function testWriteFileAtomicDefaultsToWhatAPlainWriteWouldGive()
	{
		$dir = $this->makeScratchDir('atomic');
		$atomic = $dir . 'atomic';
		$plain = $dir . 'plain';

		$this->assertTrue(e107::writeFileAtomic($atomic, 'x'));
		file_put_contents($plain, 'x');
		clearstatcache();

		$this->assertSame(fileperms($plain) & 0777, fileperms($atomic) & 0777);
	}

	public function writersThroughWriteFileAtomicProvider()
	{
		return array(
			'a direct call' => array(<<<'PHP'
$written = $dir . 'atomic';
e107::writeFileAtomic($written, 'x');
PHP
			),
			'a direct call asking for 0755' => array(<<<'PHP'
$written = $dir . 'atomic';
e107::writeFileAtomic($written, 'x', 0755);
PHP
			),
			'a cache entry' => array(<<<'PHP'
e107::getCache()->set('e107_tests_mode', 'x', true);
$written = e107::getCache()->cache_fname('e107_tests_mode');
PHP
			),
			'a combined stylesheet' => array(<<<'PHP'
file_put_contents($dir . 'a.css', 'a{color:red}');
$js = e107::getJs();
$enabled = new e107\Reflection\ReflectionProperty($js, '_cache_enabled');
$enabled->setValue($js, true);
$add = new e107\Reflection\ReflectionMethod($js, 'addCache');
$add->invoke($js, 'css', $dir . 'a.css');
$before = glob(e_WEB . 'cache/*.css');
ob_start();
$js->renderCached('css');
ob_end_clean();
$written = current(array_diff(glob(e_WEB . 'cache/*.css'), $before));
PHP
			),
			'the .htaccess that keeps scripts in a media folder from running' => array(<<<'PHP'
e107::getFile()->blockScriptExecution($dir);
$written = $dir . '.htaccess';
PHP
			),
			'that rule added to an .htaccess already there' => array(<<<'PHP'
$written = $dir . '.htaccess';
file_put_contents($written, "Options -Indexes\n");
e107::getFile()->blockScriptExecution($dir);
PHP
			),
			'a thumbnail' => array(<<<'PHP'
require_once e_HANDLER . 'e_thumbnail_class.php';
$thumbnail = new e_thumbnail();
$thumbnail->init(e107::getPref(), array('src' => 'e_IMAGE/logo.png', 'w' => 37));
$thumbnail->setDebug(true);
$thumbnail->checkSrc();
$written = $thumbnail->sendImage();
PHP
			),
		);
	}

	/**
	 * @dataProvider writersThroughWriteFileAtomicProvider
	 */
	public function testEachWriterThroughWriteFileAtomicGivesWhatAPlainWriteWouldWhereChmodIsDisabled($write)
	{
		$modes = $this->modesWrittenWhereChmodIsDisabled($write);

		$this->assertSame($modes['plain'], $modes['written']);
	}

	public function testWriteFileAtomicNeverMakesAFileAskedFor0600WiderWhereChmodIsDisabled()
	{
		$modes = $this->modesWrittenWhereChmodIsDisabled(<<<'PHP'
$written = $dir . 'private';
e107::writeFileAtomic($written, 'x', 0600);
PHP
		);

		$this->assertSame('600', $modes['written'], 'a file no chmod() can narrow must not start at the wider mode a plain write gives');
	}

	/**
	 * @param string $write PHP that writes a file into the scratch folder $dir, or anywhere, and leaves its path in $written
	 * @return array the octal modes of the file $write wrote and of a plain write beside it, from a booted child with chmod disabled and a umask of 022
	 */
	private function modesWrittenWhereChmodIsDisabled($write)
	{
		$dir = $this->makeScratchDir('atomic');

		$php = "umask(022);\n\$dir = " . var_export($dir, true) . ";\n" . $write . "\n";
		$php .= "file_put_contents(\$dir . 'plain', 'x'); clearstatcache(); ";
		$php .= "echo 'MODES ', json_encode(array('plain' => decoct(fileperms(\$dir . 'plain') & 0777), 'written' => is_string(\$written) && is_file(\$written) ? decoct(fileperms(\$written) & 0777) : null)), PHP_EOL; ";
		$php .= "@unlink(\$written);";

		list($output, $status) = $this->runInBootedCli($php, '-d disable_functions=chmod');

		$this->assertSame(0, $status, implode("\n", $output));

		return self::reportedAfter($output, 'MODES ', 'the child');
	}

	public function testWriteFileAtomicReportsAnUnwritableDirectory()
	{
		if(function_exists('posix_geteuid') && posix_geteuid() === 0)
		{
			$this->markTestSkipped('root can write anywhere, so there is no unwritable directory to try');
		}

		$dir = $this->makeScratchDir('atomic');
		$locked = $dir . 'locked/';
		mkdir($locked, 0555);
		$file = $locked . 'entry.cache.php';

		$this->assertFalse(e107::writeFileAtomic($file, 'x'));
		$this->assertFileNotExists($file);
		$this->assertSame(array(), array_values(array_diff(scandir($locked), array('.', '..'))), 'nothing was left in the directory, and nothing went to the system temp dir under a name we would not know');

		chmod($locked, 0755);
	}

	public function opcacheSettingsThatKeepAStaleCopyProvider()
	{
		return array(
			'timestamps never checked'               => array('-d opcache.validate_timestamps=0'),
			'timestamps checked once a minute'       => array('-d opcache.validate_timestamps=1 -d opcache.revalidate_freq=60'),
			'replaced in the second it was compiled' => array('-d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0'),
		);
	}

	/**
	 * Each try writes, compiles and replaces a script within one second, which a check of its modification time cannot tell apart.
	 *
	 * @dataProvider opcacheSettingsThatKeepAStaleCopyProvider
	 */
	public function testWriteFileAtomicReplacesAScriptOpcacheHasCompiled($ini)
	{
		if(!function_exists('opcache_invalidate'))
		{
			$this->markTestSkipped('OPcache is not loaded, so no compiled copy can go stale');
		}

		$dir = $this->makeScratchDir('atomic');

		$php = "define('e107_INIT', true); ";
		$php .= "require '" . addslashes(e_HANDLER . 'core_functions.php') . "'; ";
		$php .= "require '" . addslashes(e_HANDLER . 'e107_class.php') . "'; ";
		$php .= "for(\$try = 0; \$try < 10; \$try++) { ";
		$php .= "\$file = '" . addslashes($dir) . "config' . \$try . '.php'; \$second = time(); ";
		$php .= "file_put_contents(\$file, '<?php return \"old\";'); include \$file; ";
		$php .= "if(!opcache_is_script_cached(\$file)) { echo 'OPcache did not compile the first version'; exit(1); } ";
		$php .= "e107::writeFileAtomic(\$file, '<?php return \"new\";'); \$read = include \$file; ";
		$php .= "if(time() === \$second) { echo \$read; exit(0); } } ";
		$php .= "echo 'every try crossed into the next second'; exit(1);";

		list($output, $status) = $this->runInCli($php, '-d opcache.enable_cli=1 -d opcache.file_update_protection=0 ' . $ini);

		$this->assertSame(0, $status, implode("\n", $output));
		$this->assertSame(array('new'), $output, 'the include after the write runs the file as it is now, not the copy OPcache compiled before');
	}

	public function testGetFileInspectorWarnsThatACorruptCoreImageLeavesItInoperative()
	{
		$this->assertFalse(file_exists('phar://core_image.phar/core_image.json'), 'PHP keeps a loaded phar for the life of the process, so once the real core image is loaded a corrupt copy goes unseen');
		$path = e107::getFolder('system_base') . 'core_image.phar';
		$this->getModule('\Helper\Unit')->writeAppFile($path, 'not a phar archive');
		e107::getMessage()->reset(E_MESSAGE_WARNING, 'default', false);

		e107::getFileInspector();

		$warnings = e107::getMessage()->get(E_MESSAGE_WARNING, 'default', true);
		$this->assertCount(1, $warnings);
		$this->assertStringStartsWith(
			"The core integrity image is corrupt. File Inspector will be inoperative. " .
			"Resolve this issue by uploading a good copy of the core image to " . escapeshellarg(realpath($path)) . ". " .
			"If uploading with FTP, use binary transfer mode. Error message: ",
			$warnings[0]
		);
	}

}
