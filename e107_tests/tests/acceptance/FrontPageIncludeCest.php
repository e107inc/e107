<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Which front page locations the home page runs as a file: a .php file named by its path inside the site, plugin folders linked in from elsewhere included; any other location is an address the visitor is sent to.
 *
 * @see index.php  the legacy include
 * @see e107_core/controllers/index/index.php  core_index_index_controller::actionIndex(), which splits the stored location on '?'
 */
class FrontPageIncludeCest
{
	const PROBE_FILE = 'e107_tests_frontpage_probe.php';

	/** A PHP entry point of the site's own, in the root, the shape of news.php or page.php. */
	const ROOT_ENTRY = 'e107_tests_frontpage_entry.php';

	/** A PHP entry point in a plugin's folder, the shape of a plugin's own front page. */
	const PLUGIN_ENTRY = 'e107_plugins/e107_tests_frontpage/entry.php';

	/** A plugin folder that is a link to a folder outside the site, the way a shared plugin checkout is installed. */
	const LINKED_PLUGIN = 'e107_tests_frontpage_linked';

	/** A text file holding PHP, the shape of a document uploaded to the media tree. */
	const MEDIA_TEXT = 'e107_media/e107_tests_frontpage.txt';

	/** A PHP file in the media tree, which serves uploads and runs nothing. */
	const MEDIA_PHP = 'e107_media/e107_tests_frontpage.php';

	/** A PHP file in the system folder, which holds what the site writes for itself and runs nothing from a front page. */
	const SYSTEM_PHP = 'e107_system/e107_tests_frontpage.php';

	/** A file that is not PHP at all, in the root beside README.md. */
	const ROOT_TEXT = 'e107_tests_frontpage.md';

	const ENTRY_MARKER = 'p7fp entry ran';

	const RAN_MARKER = 'p7fp file ran';

	const TEXT_MARKER = 'p7fp file printed';

	/** @var array|null the front page rules the site had */
	private $stored;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$this->stored = $I->grabProbeJson('act=dump');

		$I->writeAppFile(self::ROOT_ENTRY, $this->entrySource());
		$I->writeAppFile(self::PLUGIN_ENTRY, $this->entrySource());
		$I->writeAppFile(self::MEDIA_TEXT, "<?php echo '".self::RAN_MARKER."';\n");
		$I->writeAppFile(self::MEDIA_PHP, "<?php echo '".self::RAN_MARKER."';\n");
		$I->writeAppFile(self::SYSTEM_PHP, "<?php echo '".self::RAN_MARKER."';\n");
		$I->writeAppFile(self::ROOT_TEXT, self::TEXT_MARKER."\n");
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->probe('act=restore&rules='.rawurlencode(json_encode($this->stored)));
		$I->probe('act=unlink&folder='.self::LINKED_PLUGIN);

		foreach(array(self::ROOT_ENTRY, self::PLUGIN_ENTRY, self::MEDIA_TEXT, self::MEDIA_PHP, self::SYSTEM_PHP, self::ROOT_TEXT) as $file)
		{
			$I->deleteAppFile($file);
		}
	}

	public function aFrontPageRunsTheSitesOwnEntryPointWithItsQueryString(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, self::ROOT_ENTRY.'?p7fp.42');

		$I->amOnPage('/');

		$I->seeInSource(self::ENTRY_MARKER.' [p7fp.42]');
	}

	public function aFrontPageRunsAPluginsOwnEntryPoint(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, '{e_PLUGIN}e107_tests_frontpage/entry.php?p7fp.7');

		$I->amOnPage('/');

		$I->seeInSource(self::ENTRY_MARKER.' [p7fp.7]');
	}

	public function aFrontPageRunsAPluginFolderLinkedInFromOutsideTheSite(AcceptanceTester $I)
	{
		$I->probe('act=link&folder='.self::LINKED_PLUGIN.'&source='.rawurlencode($this->entrySource()));
		$this->haveFrontPage($I, '{e_PLUGIN}'.self::LINKED_PLUGIN.'/entry.php?p7fp.9');

		$I->amOnPage('/');

		$I->seeInSource(self::ENTRY_MARKER.' [p7fp.9]');
	}

	public function aFrontPageStillShowsTheNewsPage(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, 'news.php');

		$I->amOnPage('/');

		$I->seeResponseCodeIs(200);
		$I->dontSeeInSource('destination unreachable');
	}

	public function aFrontPageDoesNotPrintAFileThatIsNotPhp(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, self::ROOT_TEXT.'?.php');

		$this->seeTheHomePageSendTo($I, self::ROOT_TEXT.'?.php', self::TEXT_MARKER);
	}

	public function aFrontPageDoesNotRunPhpHeldInATextFile(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, self::MEDIA_TEXT.'?.php');

		$this->seeTheHomePageSendTo($I, self::MEDIA_TEXT.'?.php', self::RAN_MARKER);
	}

	public function aFrontPageDoesNotRunAPhpFileInTheMediaTree(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, self::MEDIA_PHP);

		$this->seeTheHomePageSendTo($I, self::MEDIA_PHP, self::RAN_MARKER);
	}

	public function aFrontPageDoesNotRunAPhpFileInTheSystemFolder(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, self::SYSTEM_PHP);

		$this->seeTheHomePageSendTo($I, self::SYSTEM_PHP, self::RAN_MARKER);
	}

	public function aFrontPageDoesNotReadAFileOutsideTheSite(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, '../../../../../../../../etc/passwd?.php');

		$this->seeTheHomePageSendTo($I, '../../../../../../../../etc/passwd?.php', 'root:x:0:0');
	}

	public function aFrontPageTheHomePageDoesNotRunIsSentToTheAddressItsFolderShortcutNames(AcceptanceTester $I)
	{
		$this->haveFrontPage($I, '{e_BASE}'.self::MEDIA_PHP.'?p7fp.5');

		$this->seeTheHomePageSendTo($I, self::MEDIA_PHP.'?p7fp.5', self::RAN_MARKER);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address where the site sends the visitor, from its own folder
	 * @param string $marker what the home page would show had it run or printed the file
	 * @return void
	 */
	private function seeTheHomePageSendTo(AcceptanceTester $I, $address, $marker)
	{
		$I->stopFollowingRedirects();
		$I->amOnPage('/');

		$I->dontSeeInSource($marker);
		$I->seeResponseCodeIsRedirection();
		$I->assertStringEndsWith('/'.$address, $I->grabHttpHeader('Location'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $location the front page every visitor gets
	 * @return void
	 */
	private function haveFrontPage(AcceptanceTester $I, $location)
	{
		$I->probe('act=restore&rules='.rawurlencode(json_encode(array('all' => $location))));
	}

	/**
	 * @return string a PHP entry point that prints {@see FrontPageIncludeCest::ENTRY_MARKER} and the query it was given
	 */
	private function entrySource()
	{
		return "<?php\nif(!defined('e107_INIT')) { exit; }\necho '".self::ENTRY_MARKER." ['.e_QUERY.']';\n";
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$core = e107::getConfig('core');
$core->load(null, true);
$outside = sys_get_temp_dir().'/e107_tests_frontpage_'.md5(e_ROOT);
$linked = e_PLUGIN.basename(isset($_GET['folder']) ? (string) $_GET['folder'] : '');

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'dump':
		echo "PROBE_OK\n".json_encode($core->get('frontpage'))."\n";
		break;

	case 'restore':
		$rules = json_decode((string) $_GET['rules'], true);
		if($rules === null)
		{
			$core->remove('frontpage');
		}
		else
		{
			$core->set('frontpage', $rules);
		}
		$core->save(false, true, false);
		echo "PROBE_OK\n";
		break;

	case 'link':
		is_dir($outside) || mkdir($outside);
		$made = (file_put_contents($outside.'/entry.php', (string) $_GET['source']) !== false) && symlink($outside, $linked);
		echo $made ? "PROBE_OK\n" : "PROBE_LINK_FAILED\n";
		break;

	case 'unlink':
		is_link($linked) && unlink($linked);
		is_file($outside.'/entry.php') && unlink($outside.'/entry.php');
		is_dir($outside) && rmdir($outside);
		echo "PROBE_OK\n";
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\n";
}
PHP;
	}
}
