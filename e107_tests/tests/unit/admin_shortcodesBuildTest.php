<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {ADMIN_SITEINFO=build} and the build it reads from ver.php's stamp.
 */
class admin_shortcodesBuildTest extends \Test\Unit
{
	use \Test\ScratchFiles;

	const HASH = '2e6ad87bd225cbcd1213d87466f33b256f1d1408';

	const TIME = 1764238740;

	const STAMP = self::HASH.' '.self::TIME;

	const PLACEHOLDER = '$Format:%H %ct$';

	const RELEASE_VERSION = '2.4.0-alpha1';

	const GIT_VERSION = '2.4.0 (git)';

	const LINKED_HASH = " &middot; <a href='https://github.com/e107inc/e107/commit/".self::HASH."' target='_blank' rel='noopener noreferrer'>2e6ad87bd2</a>";

	/** @var admin_shortcodes */
	private $sc;

	protected function _before()
	{
		e107::coreLan('footer', true);

		require_once(e_CORE.'shortcodes/batch/admin_shortcodes.php');

		$this->sc = $this->make('admin_shortcodes');
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	public function testTheFooterLineNamesTheVersionVerPhpGives()
	{
		$line = (string) $this->sc->sc_admin_siteinfo('build');

		self::assertStringStartsWith('e107 v'.$this->installedVersion(), $line);
		self::assertStringNotContainsString('<br', $line, 'The build option rendered the Site Info panel.');
	}

	public function testTheSiteInfoPanelNamesTheVersionVerPhpGives()
	{
		self::assertStringContainsString(FOOTLAN_3.' '.$this->installedVersion(), (string) $this->sc->sc_admin_siteinfo());
	}

	public function testTheCoreAdminFooterPlacesTheBuildLine()
	{
		self::assertStringContainsString('<div class="admin-build">{ADMIN_SITEINFO=build}</div>', e107::getCoreTemplate('admin', 'footer'));
	}

	public function testAReleaseVerPhpNamesItsVersionAndNoCommit()
	{
		$build = $this->readBuild($this->releaseVerFile());

		self::assertSame($this->build(self::RELEASE_VERSION), $build);
		self::assertSame(self::RELEASE_VERSION, $this->renderBuild($build));
	}

	public function testAnExpandedStampNamesTheCommitAndItsTime()
	{
		self::assertSame($this->build(self::GIT_VERSION, self::HASH, self::TIME), $this->readBuild($this->stampedVerFile(self::STAMP)));
	}

	public function testTheCommitIsLinkedByItsShortHashAndDated()
	{
		$expected = self::GIT_VERSION.self::LINKED_HASH.' &middot; '.e107::getDate()->convert_date(self::TIME, '%d %b %Y');

		self::assertSame($expected, $this->renderBuild($this->build(self::GIT_VERSION, self::HASH, self::TIME)));
	}

	public function testACommitWithNoTimeIsNotDated()
	{
		self::assertSame(self::GIT_VERSION.self::LINKED_HASH, $this->renderBuild($this->build(self::GIT_VERSION, self::HASH)));
	}

	public function testTheVersionIsEncoded()
	{
		self::assertSame('2.4.0 &lt;b&gt;', $this->renderBuild($this->build('2.4.0 <b>')));
	}

	/**
	 * @dataProvider unexpandedStamps
	 * @param string $stamp
	 */
	public function testAStampThatIsNotAnExpandedCommitNamesNoCommit($stamp)
	{
		self::assertSame($this->build(self::GIT_VERSION), $this->readBuild($this->stampedVerFile($stamp)));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function unexpandedStamps()
	{
		return array(
			'malformed: short hash'      => array('2e6ad87bd2 '.self::TIME),
			'malformed: upper case'      => array(strtoupper(self::HASH).' '.self::TIME),
			'malformed: no time'         => array(self::HASH),
			'malformed: trailing line'   => array(self::STAMP."\n"),
			'malformed: markup appended' => array(self::STAMP.'<b>'),
			'empty'                      => array(''),
			'placeholder'                => array(self::PLACEHOLDER),
		);
	}

	/**
	 * Builds an archive the way GitHub does, from a scratch repository holding this tree's .gitattributes and ver.php.
	 */
	public function testGitArchiveStampsVerPhpAndLeavesTheAttributesOut()
	{
		exec('git --version 2>&1', $output, $status);
		if($status !== 0)
		{
			self::markTestSkipped('git is not installed');
		}

		$repo = $this->makeScratchDir('build_repo');
		$this->writeScratchFile($repo.'.gitattributes', file_get_contents(e_BASE.'.gitattributes'));
		$this->writeScratchFile($repo.'e107_admin/ver.php', file_get_contents(e_ADMIN.'ver.php'));

		$this->gitIn($repo, 'init -q');
		$this->gitIn($repo, 'add .gitattributes e107_admin/ver.php');
		$this->gitIn($repo, '-c user.name=e107 -c user.email=e107@example.test -c commit.gpgsign=false commit -q -m stamp');
		$head = trim($this->gitIn($repo, 'rev-parse HEAD'));

		$export = $this->makeScratchDir('build_export');
		$this->gitIn($repo, 'archive -o '.escapeshellarg($export.'build.tar').' HEAD');
		exec('tar -xf '.escapeshellarg($export.'build.tar').' -C '.escapeshellarg($export), $output, $status);
		self::assertSame(0, $status, 'tar could not unpack the archive');

		self::assertFileDoesNotExist($export.'.gitattributes');
		self::assertSame($head, $this->readBuild($export.'e107_admin/ver.php')['commit']);
		self::assertSame('', $this->readBuild($repo.'e107_admin/ver.php')['commit'], 'The working tree did not keep the placeholder literal.');
	}

	/**
	 * @return string ver.php's version, encoded
	 */
	private function installedVersion()
	{
		$e107info = array();
		include(e_ADMIN.'ver.php');

		return htmlspecialchars($e107info['e107_version'], ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param string $version
	 * @param string $commit
	 * @param int $time
	 * @return array{version: string, commit: string, time: int} as {@see admin_shortcodes::readBuild()} returns it
	 */
	private function build($version, $commit = '', $time = 0)
	{
		return array('version' => $version, 'commit' => $commit, 'time' => $time);
	}

	/**
	 * @param string $verFile
	 * @return array{version: string, commit: string, time: int}
	 */
	private function readBuild($verFile)
	{
		return $this->callPrivate('readBuild', array($verFile));
	}

	/**
	 * @param array{version: string, commit: string, time: int} $build
	 * @return string
	 */
	private function renderBuild(array $build)
	{
		return $this->callPrivate('renderBuild', array($build));
	}

	/**
	 * @param string $method
	 * @param array $arguments
	 * @return mixed
	 */
	private function callPrivate($method, array $arguments)
	{
		$reflection = new ReflectionMethod('admin_shortcodes', $method);
		$reflection->setAccessible(true);

		return $reflection->invokeArgs($this->sc, $arguments);
	}

	/**
	 * @return string the path of a ver.php as the release build writes it
	 */
	private function releaseVerFile()
	{
		return $this->verFile('$e107info[\'e107_version\'] = '.var_export(self::RELEASE_VERSION, true).';');
	}

	/**
	 * @param string $stamp what e107_commit holds
	 * @return string the path of a ver.php naming GIT_VERSION and that stamp
	 */
	private function stampedVerFile($stamp)
	{
		return $this->verFile('$e107info[\'e107_version\'] = '.var_export(self::GIT_VERSION, true).";\n".'$e107info[\'e107_commit\'] = '.var_export($stamp, true).';');
	}

	/**
	 * @param string $body the assignments to $e107info
	 * @return string the path of a ver.php holding them
	 */
	private function verFile($body)
	{
		return $this->writeScratchFile($this->makeScratchDir('build_ver').'ver.php', "<?php\nif (!defined('e107_INIT')) { exit; }\n".$body."\n");
	}

	/**
	 * @param string $repo
	 * @param string $arguments
	 * @return string what git wrote
	 */
	private function gitIn($repo, $arguments)
	{
		$output = array();
		exec('git -C '.escapeshellarg($repo).' '.$arguments.' 2>&1', $output, $status);
		self::assertSame(0, $status, "git $arguments: ".implode("\n", $output));

		return implode("\n", $output);
	}
}
