<?php


class InstallCest
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	const MYSQL_PREFIX = 'e107_';

	public function _before(AcceptanceTester $I)
	{
		$I->unlinkE107ConfigFromTestEnvironment();
		$this->dropAllDbTables($I);
	}

	public function _after(AcceptanceTester $I)
	{
	}

	// tests
	public function installWelcomePageContainsExpectedContent(AcceptanceTester $I)
	{
		$I->amOnPage('/install.php');
		$I->see("e107 Installation :: Step 1");
		$I->see("Language Selection");
	}

	// Phase 2 regression coverage (GHSA-c8h6-wpj3-4cr8 follow-up): the signed
	// wizard state, resume gate, and the schema-gated unattended entry.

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
		$I->assertSame(["Joe's Site"], $this->attributesOf($I->grabPageSource(), "//input[@id='sitename']/@value"));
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
		$I->assertSame(["o'brien@example.com"], $this->attributesOf($I->grabPageSource(), "//input[@id='email']/@value"));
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
		$I->assertSame(["o'brien@example.com"], $this->attributesOf($I->grabPageSource(), "//input[@id='email']/@value"));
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

	public function unattendedInstallRefusedOnceLocked(AcceptanceTester $I)
	{
		$I->wantTo("Refuse a repeat ?create_tables once the database already holds an e107 install");

		// A finished interactive install populates the database.
		$this->installe107($I);

		$db = $I->getDbModule();
		$dbh = $db->_getDbh();

		// Drop the admin user table, then replay the unattended URL with the real
		// database credentials.
		$dbh->exec('SET FOREIGN_KEY_CHECKS=0;');
		$dbh->exec('DROP TABLE IF EXISTS `'.self::MYSQL_PREFIX.'user`');
		$dbh->exec('SET FOREIGN_KEY_CHECKS=1;');

		$I->amOnPage('/install.php?create_tables=1&username='.urlencode($db->_getDbUsername()).'&password='.urlencode($db->_getDbPassword()));

		// The remaining schema must make the replay a no-op: the credential check
		// is never reached, so the user table is not recreated and the site cannot
		// be silently re-provisioned/taken over.
		$tables = $dbh->query("SHOW TABLES LIKE '".self::MYSQL_PREFIX."user'")->fetchAll(\PDO::FETCH_COLUMN);
		\PHPUnit\Framework\Assert::assertEmpty($tables, 'An installed site must refuse unattended re-provisioning, so the user table is not recreated.');
	}

	public function installDefault(AcceptanceTester $I)
	{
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

	/**
	 * The site every other Cest starts from: the suite runner installs it with this test once per run and clones it into each Cest's sandbox.
	 *
	 * Signing in leaves the admin's password stored as the suites' cheap hash for every Cest to inherit.
	 *
	 * @group site-template
	 */
	public function installVoux(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 with Voux theme");
		$this->installe107($I, array('sitetheme'=>'voux'));
		$this->checkAdminButtonWelcomeMessage($I);
		$this->testNoUpdatesRequired($I);
		$this->checkTinyMceIsInstalled($I);
	}

	private function installe107(AcceptanceTester $I, $params = array())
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

		$I->fillField('u_name',     'admin');
		$I->fillField('d_name',     'admin');
		$I->fillField('pass1',      'admin');
		$I->fillField('pass2',      'admin');
		$I->fillField('email',      'admin@admin.com');

		$I->click('submit');

		// Step 6

		$I->see("Website Preferences", 'h3');
		$I->fillField('sitename',     'Test Site');

		if(!empty($params['sitetheme']))
		{
			$I->selectOption('sitetheme', $params['sitetheme']);
		}

		$I->click('submit');

		// Step 7

		$I->see("Install Confirmation", 'h3');

		$I->click('submit');

		// Step 8

		$I->see("Installation Complete", 'h3');

		// Leave the installer the way a visitor does, by operating its own
		// control. This step used to jump straight to /index.php with
		// amOnPage(), which never exercised the hand-over and so never noticed
		// that it was a POST the finished site refuses.
		$I->click('#submit');

		$I->dontSee('Unauthorized access!');
		$I->seeInCurrentUrl('index.php');

		if(!empty($params['sitetheme']))
		{
			$I->seeInSource('e107_themes/'.$params['sitetheme']);
		}

	}

	private function testNoUpdatesRequired(AcceptanceTester $I)
	{
		// first Login
		$I->loginAsAdmin();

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
