<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * Records what {@see eRequest} does with the legacy constants.
 */
class eRequestTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const REPORT = 'E_REQUEST=';

	public function testALegacyQueryStringFromARouteCannotEndTheMarkupItIsPrintedIn()
	{
		$given = "tag=x\"><b id='t'>{e_TOKEN}&page=0";
		$report = $this->legacyReport("\$request->setLegacyQstring(".var_export($given, true).")->setLegacyPage();");

		self::assertSame('tag=x%22%3E%3Cb id=%27t%27%3E%7Be_TOKEN%7D&page=0', $report['e_QUERY']);
		self::assertSame($report['e_QUERY'], $report['QUERY_STRING']);
		self::assertSame(array('tag' => "x\"><b id='t'>{e_TOKEN}", 'page' => '0'), $report['GET']);
	}

	/**
	 * @dataProvider queriesPhpHasAlreadyRead
	 * @param string $query
	 * @param array $get
	 */
	public function testTheRequestsOwnQueryStringIsNotReadIntoTheQueryASecondTime($query, $get)
	{
		$report = $this->legacyReport("\$request->setLegacyQstring()->setLegacyPage();", "\$_SERVER['QUERY_STRING'] = ".var_export($query, true)."; \$_GET = ".var_export($get, true)."; ");

		self::assertSame($get, $report['GET']);
	}

	/**
	 * @return array
	 */
	public function queriesPhpHasAlreadyRead()
	{
		return array(
			'an encoded separator, equals sign and plus' => array('q=a%26b%3Dc%2Bd', array('q' => 'a&b=c+d')),
			'an encoded quote' => array('q=O%27Brien', array('q' => "O'Brien")),
		);
	}

	/**
	 * Runs $act on a new request in a booted child on the single entry point, which leaves e_QUERY for the request to define, and reports what it left.
	 *
	 * @param string $act statements run on $request
	 * @param string $arrange statements run before the request is built
	 * @return array e_QUERY, QUERY_STRING and GET
	 */
	private function legacyReport($act, $arrange = "\$_GET = array(); ")
	{
		list($output) = $this->runInBootedCliDefining(array('e_SINGLE_ENTRY' => true),
			$arrange."\$request = new eRequest(); ".$act
			." echo \"\\n".self::REPORT."\", json_encode(array('e_QUERY' => e_QUERY, 'QUERY_STRING' => \$_SERVER['QUERY_STRING'], 'GET' => \$_GET)), \"\\n\";",
			self::buffered());

		return self::reportedAfter($output, self::REPORT, 'the child that set the legacy constants');
	}
}
