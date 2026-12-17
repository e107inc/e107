<?php


class InstallCest
{
	/** The first line of LANINS_061, which the last step answers with when a core table cannot be created. */
	const TABLES_NOT_CREATED = 'e107 was unable to create all of the required database tables.';

	/** The first table core_sql.php creates, under the installer's default prefix. */
	const FIRST_CORE_TABLE = 'e107_admin_log';

	/** What the Website Preferences step says above the privacy tiers it offers. */
	const PRIVACY_DISCLOSURE = "Once it is installed, e107 can contact e107.org and the e107 project's download sites for such things as update checks, news in the admin area and the plugin and theme catalogue; this installer contacts neither. Each request lets the server see the IP address this site connects from, as any request does, and none sends this site's name or web address. The tier chosen here can be changed later in Admin -> Settings -> Privacy.";

	/** The name the step gives each privacy tier and the sentence it puts under the name, by the value the tier's radio button posts. */
	const PRIVACY_TIERS = array(
		'functional' => array('Functional', "e107 contacts e107.org and the e107 project's download sites when an administrator asks for something that needs them, and automatically for such things as update checks and news in the admin area. Each of those can be switched off on its own once the site is installed; Admin -> Settings -> Privacy shows where."),
		'dark'       => array('Dark', "e107 never contacts e107.org or the e107 project's download sites, whatever an administrator asks for. Whatever needs them does not work, such as update checks and finding plugins, themes and language packs."),
		'survey'     => array('Survey', "e107 does what it does in Functional. Each core update check also tells e107.org five facts about this site: its e107 version, its PHP version, the folder name of its theme, how many plugins are installed and its default language. This lets the e107 project see what e107 sites run. e107.org is not told this site's name or web address, anything about its administrators or members, or which plugins are installed. A new site has the core update check switched on, so it sends the five facts automatically from the first time an administrator opens the admin area. Admin -> Settings -> Privacy shows the values that are sent."),
	);

	public function _before(AcceptanceTester $I)
	{
		$I->unlinkE107ConfigFromTestEnvironment();
		$this->dropAllDbTables($I);
	}

	public function _after(AcceptanceTester $I)
	{
	}

	// tests

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	/*public function installWelcomePageContainsExpectedContent(AcceptanceTester $I)
	{
		$I->amOnPage('/install.php');
		$I->see("Installation :  Step 1 of 8");
		$I->see("Language Selection");
	}*/

	public function installDefault(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->wantTo("Install e107 with default settings"); // bootstrap5.
		$this->installe107($I);
		$this->checkAdminButtonWelcomeMessage($I);
		$this->testNoUpdatesRequired($I);
		$this->checkTinyMceIsInstalled($I);
	//	$this->checkBootstrap5Navigation($I);

	}
/*
	public function installBootstrap3(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 with bootstrap3");
		$this->installe107($I, array('sitetheme'=>'bootstrap3'));
		$this->checkAdminButtonWelcomeMessage($I);
		$this->testNoUpdatesRequired($I);
		$this->checkTinyMceIsInstalled($I);

		// Check install.xml Custom Fields in Page table.
		$I->amOnPage('/page.php?id=4');
		$I->see("22 Aug 2018");
		$I->see("United States");
		$I->see("Blue");

	}*/

	public function installVoux(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 with Voux theme");
		$this->installe107($I, array('sitetheme'=>'voux'));
		$this->checkAdminButtonWelcomeMessage($I);
		$this->testNoUpdatesRequired($I);
		$this->checkTinyMceIsInstalled($I);
	}

	public function installAsksForThePrivacyTier(AcceptanceTester $I)
	{
		$I->wantTo("See the installer say what e107 contacts and offer the privacy tiers, Functional chosen");

		$this->reachWebsitePreferences($I);

		$I->see('Privacy tier', 'label');
		$I->see(self::PRIVACY_DISCLOSURE);
		$I->seeNumberOfElements('input[type=radio][name=privacy_tier]', count(self::PRIVACY_TIERS));

		foreach(self::PRIVACY_TIERS as $tier => $wording)
		{
			$I->seeElement('input[type=radio][name=privacy_tier][value='.$tier.']');
			$I->see($wording[0], 'label');
			$I->see($wording[1], 'label');
		}

		$this->seePrivacyTierChosen($I, 'functional');
	}

	public function installKeepsThePrivacyTierChosenWhenItsStepIsShownAgain(AcceptanceTester $I)
	{
		$I->wantTo("Go back from the confirmation and see the privacy tier I chose still chosen, whatever was posted since that the installer does not offer");

		$this->reachInstallConfirmation($I, array('privacy_tier' => 'dark'));
		$I->click('back');
		$this->seePrivacyTierChosen($I, 'dark');

		$this->postPrivacyTier($I, 'everything');
		$I->click('back');
		$this->seePrivacyTierChosen($I, 'dark');
	}

	public function installKeepsThePrivacyTierChosenWhenItsStepIsRefused(AcceptanceTester $I)
	{
		$I->wantTo("Leave the site's name empty and see the step come back with the privacy tier I chose still chosen");

		$this->reachWebsitePreferences($I);
		$I->submitForm('#pref_info', array('sitename' => '', 'privacy_tier' => 'dark'), 'submit');

		$this->seePrivacyTierChosen($I, 'dark');
	}

	public function installWithTheDarkTierContactsNothing(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 in the Dark privacy tier and see neither the installer nor the first admin pages try to leave the site");

		$this->installe107($I, array('privacy_tier' => 'dark'));
		$this->loginToAdmin($I);

		$I->amOnPage(\Test\PrivacyJourney::DASHBOARD);
		$I->seeInSource("'s Control Panel");

		$I->amOnPage(\Test\PrivacyJourney::FIND_PLUGINS);
		$I->see('Find Plugins');
		$I->see(\Test\PrivacyJourney::REFUSED);
	}

	public function installWithTheSurveyTierStoresSurveyAndChecksForUpdatesFromTheFirstAdminPage(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 in the Survey privacy tier and see the admin area make an update check when I first open it, as the installer said a new site does");
		$I->expectOutboundRequest('e107.org');

		$this->installe107($I, array('privacy_tier' => 'survey'));
		$this->loginToAdmin($I);

		$I->amOnPage(\Test\PrivacyJourney::DASHBOARD);
		$I->seeInSource("'s Control Panel");

		$I->amOnPage('/e107_admin/privacy.php');
		$I->seeElement('input[name=privacy_tier][value=survey][checked]');
		$I->seeNumberOfElements('#privacy-survey tbody tr', 5);

		$I->amOnPage('/e107_admin/privacy.php?mode=main&action=contacts');
		$attempts = array_combine(
			$I->grabMultiple('table.adminlist tbody td:first-child strong'),
			$I->grabMultiple('table.adminlist tbody td:nth-child(6)')
		);
		$I->assertStringNotContainsString('None recorded', $attempts['Core update check'], 'a new site has the update check on, so opening the admin area has to have made one');
	}

	public function installWithAPrivacyTierThatIsNotOfferedStoresFunctional(AcceptanceTester $I)
	{
		$I->wantTo("Post a privacy tier the installer does not offer and see the site installed as Functional");

		$this->reachWebsitePreferences($I);
		$this->postPrivacyTier($I, 'everything');
		$this->finishInstall($I);

		$I->seeCorePrefInDatabase('privacy_tier', 'functional');
	}

	public function installedSiteBlocksTheInstaller(AcceptanceTester $I)
	{
		$I->wantTo("Block the interactive installer once the site is installed (fail closed on e107_config.php)");

		$this->installe107($I);

		// A completed install must refuse to run the wizard again; reinstalling
		// requires removing e107_config.php from the filesystem.
		$I->amOnPage('/install.php');
		$I->see('already installed');
		$I->dontSee('Language Selection');

		// The unattended entry must also be refused (the existing install blocks it).
		$db = $I->getDbModule();
		$I->amOnPage('/install.php?create_tables=1&username='.urlencode($db->_getDbUsername()).'&password='.urlencode($db->_getDbPassword()));
		$I->dontSee('Language Selection');
	}

	public function installResumesFromPastedState(AcceptanceTester $I)
	{
		$I->wantTo("Resume a locked install by pasting the saved state after the session is lost");

		// Stage 1 -> 2 mints the provisioning lock and signs the wizard state.
		$I->amOnPage('/install.php');
		$I->selectOption('language', 'English');
		$I->click('start');
		$I->see('MySQL Server Details', 'h3');

		$savedState = $I->grabValueFrom('input[name=previous_steps]');
		$I->assertNotEmpty($savedState, 'Stage 2 must hand back signed wizard state.');

		// Lose the session: drop the convenience cookie so the next request has no
		// valid state and is gated behind the paste prompt.
		$I->resetInstallStateCookie();
		$I->amOnPage('/install.php');
		$I->see('already in progress');

		// A tampered blob must not unlock the gate.
		$tampered = substr($savedState, 0, -1).($savedState[strlen($savedState) - 1] === 'a' ? 'b' : 'a');
		$I->fillField(['name' => 'previous_steps'], $tampered);
		$I->click('start');
		$I->see('already in progress');

		// The genuine saved state resumes the wizard at the database step.
		$I->fillField(['name' => 'previous_steps'], $savedState);
		$I->click('start');
		$I->see('MySQL Server Details', 'h3');
	}

	public function installCookieAutoResumeAvoidsGate(AcceptanceTester $I)
	{
		$I->wantTo("Auto-resume from the cookie instead of gating when a lock already exists");

		$I->amOnPage('/install.php');
		$I->selectOption('language', 'English');
		$I->click('start');
		$I->see('MySQL Server Details', 'h3');

		// Cookie present: a bare GET must not gate.
		$I->amOnPage('/install.php');
		$I->dontSee('already in progress');

		// Cookie gone: the same bare GET falls back to the paste gate.
		$I->resetInstallStateCookie();
		$I->amOnPage('/install.php');
		$I->see('already in progress');
	}

	public function installCookieResumesAPageLoadButNotAPostedForm(AcceptanceTester $I)
	{
		$I->wantTo("Resume from the cookie on a page load, but gate a form posted without its own state");

		$I->amOnPage('/install.php');
		$I->selectOption('language', 'English');
		$I->click('start');
		$I->see('MySQL Server Details', 'h3');

		$I->sendPostRequest('/install.php', ['stage' => 3]);
		$I->see('already in progress');
	}

	public function installShowsASiteNameWithAnApostropheBackInFull(AcceptanceTester $I)
	{
		$I->wantTo("Show a site name holding an apostrophe back in full when the preferences step asks again");

		$I->amOnPage('/install.php');
		$I->sendPostRequest('/install.php', [
			'stage'    => 7,
			'u_name'   => 'admin',
			'pass1'    => 'install-pw-1',
			'pass2'    => 'install-pw-1',
			'sitename' => "Joe's Site",
		]);
		$I->assertSame(["Joe's Site"], self::boxValues($I, 'sitename'));
	}

	public function installShowsAnEmailAddressWithAnApostropheBackInFull(AcceptanceTester $I)
	{
		$I->wantTo("Show an email address holding an apostrophe back in full when the administrator step asks again");

		$this->reachTheAdministratorStep($I);
		$I->fillField('u_name', 'admin');
		$I->fillField('pass1', 'install-pw-1');
		$I->fillField('pass2', 'install-pw-2');
		$I->fillField('email', "o'brien@example.com");
		$I->click('submit');
		$this->journalTheSiteFolderAtTheAppRoot($I);

		$I->see('Administration', 'h3');
		$I->assertSame(["o'brien@example.com"], self::boxValues($I, 'email'));
	}

	public function installShowsAStoredEmailAddressInFullAfterGoingBack(AcceptanceTester $I)
	{
		$I->wantTo("Show the stored email address in full when going back from the preferences step");

		$this->reachTheAdministratorStep($I);
		$I->fillField('u_name', 'admin');
		$I->fillField('d_name', 'admin');
		$I->fillField('pass1', 'install-pw-1');
		$I->fillField('pass2', 'install-pw-1');
		$I->fillField('email', "o'brien@example.com");
		$I->click('submit');
		$I->see('Website Preferences', 'h3');
		$I->click(['name' => 'back']);
		$this->journalTheSiteFolderAtTheAppRoot($I);

		$I->see('Administration', 'h3');
		$I->assertSame(["o'brien@example.com"], self::boxValues($I, 'email'));
	}

	/**
	 * @return string[] the value of each box whose id is $id on the page $I last received, read as a browser builds the page
	 */
	private static function boxValues(AcceptanceTester $I, $id)
	{
		return (new \Symfony\Component\DomCrawler\Crawler($I->grabPageSource()))->filterXPath("//input[@id='".$id."']")->extract(array('value'));
	}

	private function reachTheAdministratorStep(AcceptanceTester $I)
	{
		$db = $I->getDbModule();

		$I->amOnPage('/install.php');
		$I->selectOption('language', 'English');
		$I->click('start');
		$I->fillField('server', $db->_getDbHostname());
		$I->fillField('name', $db->_getDbUsername());
		$I->fillField('password', $db->_getDbPassword());
		$I->fillField('db', $db->_getDbName());
		$I->uncheckOption('createdb');
		$I->click('submit');
		$I->click('submit');
		$I->click('continue_install');
		$I->see('Administration', 'h3');
	}

	/**
	 * Asking for the administrator step again makes a folder named after the site at the app root; journaled, the harness takes it back.
	 */
	private function journalTheSiteFolderAtTheAppRoot(AcceptanceTester $I)
	{
		\Helper\AppFileRegistry::didWrite(substr(md5($I->getDbModule()->_getDbName().'.'.\Helper\E107Base::E107_MYSQL_PREFIX), 0, 10));
	}

	public function installShowsTheDatabaseServersErrorAsText(AcceptanceTester $I)
	{
		$I->wantTo("Show the database server's error message as text when the connection fails");

		$message = "<b data-error-markup='1'>refused</b>";
		$server = proc_open(escapeshellarg(PHP_BINARY).' '.escapeshellarg(codecept_data_dir('mysql-error-greeting.php')).' '.escapeshellarg($message), [1 => ['pipe', 'w']], $pipes);

		try
		{
			$port = trim(fgets($pipes[1]));
			$I->amOnPage('/install.php');
			$I->sendPostRequest('/install.php', [
				'stage'    => 3,
				'server'   => '127.0.0.1:'.$port,
				'name'     => 'e107',
				'password' => 'e107',
				'db'       => 'e107',
				'prefix'   => \Helper\E107Base::E107_MYSQL_PREFIX,
			]);
		}
		finally
		{
			fclose($pipes[1]);
			proc_close($server);
		}

		$I->see($message);
	}

	public function installErrorPageDoesNotLeakProvisioningToken(AcceptanceTester $I)
	{
		$I->wantTo("Keep the provisioning token and credentials out of the installer error/debug output");

		// Stage 1 -> 2 mints the provisioning token and loads it for the next request.
		$I->amOnPage('/install.php');
		$I->selectOption('language', 'English');
		$I->click('start');
		$I->see('MySQL Server Details', 'h3');

		// Force an out-of-range stage so the server reaches the error/debug render
		// path while a token is loaded. The stage-2 form already carries the valid
		// signed state in its hidden previous_steps field.
		$I->submitForm('#versions', ['stage' => 999], 'submit');

		// The error path must render only the structured error, never the e_install
		// object: it holds the private $token (the HMAC signing key) and the
		// submitted credentials, none of which may leak into the response.
		$I->see('makes no sense');                  // confirms the error path was hit
		$I->dontSeeInSource('e_install Object');    // print_r() dump of $this
		$I->dontSeeInSource(':e_install:private');  // print_r() private-property marker
	}

	public function installTableCreationErrorPageNamesNoStatisticsAddress(AcceptanceTester $I)
	{
		$I->wantTo("See the installer's table-creation error page ask the browser for nothing at e107.org");

		$dbh = $I->getDbModule()->_getDbh();
		$this->plantAViewTheInstallerCannotDrop($dbh);

		try
		{
			$this->reachInstallConfirmation($I);
			$I->click('submit');

			$I->see(self::TABLES_NOT_CREATED);
			$I->dontSeeInSource(\Helper\Acceptance::STATISTICS_ADDRESS);
		}
		finally
		{
			$dbh->exec('DROP VIEW `'.self::FIRST_CORE_TABLE.'`');
		}
	}

	private function plantAViewTheInstallerCannotDrop(\PDO $dbh)
	{
		$dbh->exec('DROP TABLE IF EXISTS `'.self::FIRST_CORE_TABLE.'`');
		$dbh->exec('CREATE VIEW `'.self::FIRST_CORE_TABLE.'` AS SELECT 1 AS one');
	}

	private function reachInstallConfirmation(AcceptanceTester $I, $params = array())
	{
		$this->reachWebsitePreferences($I, $params);

		$I->fillField('sitename',     'Test Site');

		if(!empty($params['sitetheme']))
		{
			$I->selectOption('sitetheme', $params['sitetheme']);
		}

		if(!empty($params['privacy_tier']))
		{
			$I->selectOption('privacy_tier', $params['privacy_tier']);
		}

		$I->click('submit');

		// Step 7

		$I->see("Install Confirmation", 'h3');
	}

	private function postPrivacyTier(AcceptanceTester $I, $tier)
	{
		$I->submitForm('#pref_info', array('sitename' => 'Test Site', 'privacy_tier' => $tier), 'submit');
		$I->see("Install Confirmation", 'h3');
	}

	private function seePrivacyTierChosen(AcceptanceTester $I, $tier)
	{
		$I->see("Website Preferences", 'h3');
		$I->seeNumberOfElements('input[name=privacy_tier][checked]', 1);
		$I->seeOptionIsSelected('input[name=privacy_tier]', $tier);
	}

	private function reachWebsitePreferences(AcceptanceTester $I, $params = array())
	{
		// Step 1

		$I->amOnPage('/install.php');
		$I->selectOption("language", 'English');
		$I->click('start');

		// Step 2

		$I->see("MySQL Server Details", 'h3');

		$db = $I->getDbModule();

		$database = !empty($params['db']) ? $params['db'] : $db->_getDbName();

		$I->fillField('server',     $db->_getDbHostname());
		$I->fillField('name',       $db->_getDbUsername());
		$I->fillField('password',   $db->_getDbPassword());
		$I->fillField('db',         $database);

		if(empty($params['db']))
		{
			$I->uncheckOption('createdb');
		}

		$I->click('submit');

		// Step 3

		$I->see("MySQL Connection Verification", 'h3');
		$I->see("Connection to the MySQL server established and verified");
		$I->see("Found existing database");

		$I->click('submit');

		// Step 4

		$I->see("PHP and MySQL Versions Check / File Permissions Check");

		try
		{
			$I->see('You might have an existing installation'); //XXX Triggered if e107_config.php is not empty
		}
		catch (Exception $e)
		{
			$I->dontSee('You might have an existing installation');
		}

		$I->click('continue_install');

		// Step 5

		$I->see("Administration", 'h3');

		$I->fillField('u_name',     \Helper\AdminLogin::ADMIN_USER);
		$I->fillField('d_name',     \Helper\AdminLogin::ADMIN_USER);
		$I->fillField('pass1',      \Helper\AdminLogin::ADMIN_PASS);
		$I->fillField('pass2',      \Helper\AdminLogin::ADMIN_PASS);
		$I->fillField('email',      'admin@admin.com');

		$I->click('submit');

		// Step 6

		$I->see("Website Preferences", 'h3');
	}

	private function installe107(AcceptanceTester $I, $params = array())
	{
		$this->reachInstallConfirmation($I, $params);
		$this->finishInstall($I);

		if(!empty($params['sitetheme']))
		{
			$I->seeInSource('e107_themes/'.$params['sitetheme']);
		}

		$I->seeCorePrefInDatabase('privacy_tier', empty($params['privacy_tier']) ? 'functional' : $params['privacy_tier']);
	}

	private function finishInstall(AcceptanceTester $I)
	{
		$I->click('submit');

		// Step 8

		$I->see("Installation Complete", 'h3');
		$I->dontSeeInSource(\Helper\Acceptance::STATISTICS_ADDRESS);

		// Leave the installer the way a visitor does, by operating its own
		// control. This step used to jump straight to /index.php with
		// amOnPage(), which never exercised the hand-over and so never noticed
		// that it was a POST the finished site refuses.
		$I->click('#submit');

		$I->dontSee('Unauthorized access!');
		$I->seeInCurrentUrl('index.php');
	}

	private function loginToAdmin(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/admin.php');
		$I->fillField('authname', \Helper\AdminLogin::ADMIN_USER);
		$I->fillField('authpass', \Helper\AdminLogin::ADMIN_PASS);
		$I->click('authsubmit');
		$I->dontSeeInSource('Unauthorized access!');
	}

	private function testNoUpdatesRequired(AcceptanceTester $I)
	{
		// first Login
		$this->loginToAdmin($I);

		$I->amOnPage('/e107_admin/e107_update.php?[debug=basic+]');
		$I->wantTo("Check there are no updates required after install");

		$I->dontSee("Update", 'button span');
	}


	private function checkTinyMceIsInstalled(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/admin.php');
		$I->seeInSource('TinyMce4');
		$I->amOnPage('/e107_plugins/tinymce4/admin_config.php');
		$I->see("Paste as text by default");
	}
/*
	private function checkBootstrap5Navigation(AcceptanceTester $I)
	{
		$I->amOnPage('/article-1');
		$I->see('Chapter 1');

		$I->amOnPage('/gallery/gallery-1');
		$I->see('horse');

		$I->amOnPage('/terms-of-use');
		$I->see('Terms of Use','.breadcrumb-item');
	}*/


	private function checkAdminButtonWelcomeMessage(AcceptanceTester $I)
	{
		$I->seeInSource('btn-large " href="e107_admin/admin.php">Go to Admin area</a>');

	}

	/**
	 * @param AcceptanceTester $I
	 */
	private function dropAllDbTables(AcceptanceTester $I)
	{
		$db = $I->getDbModule();
		$db->_cleanup();
	}

}
