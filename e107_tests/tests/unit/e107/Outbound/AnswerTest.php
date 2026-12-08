<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * The one shape a gated request answers in: whatever body the server sent, the transport's account only when the request failed, and a refusal by the tier told apart from a request that failed.
 */
class AnswerTest extends \Test\Unit
{
	public function testASuccessCarriesItsBodyAndNoReason()
	{
		$answer = new Answer('', '<e107/>');

		self::assertTrue($answer->succeeded());
		self::assertFalse($answer->refused());
		self::assertSame('<e107/>', $answer->body());
		self::assertSame('', $answer->reason());
		self::assertSame('', $answer->detail());
	}

	public function testASuccessKeepsNoAccountOfAFailure()
	{
		$answer = new Answer('', '<e107/>', 'Curl error: 28, an earlier request timed out');

		self::assertTrue($answer->succeeded());
		self::assertSame('', $answer->detail());
	}

	public function testAnAnswerWithAFailingStatusCarriesItsReasonAndTheBodyThatCameWithIt()
	{
		$answer = new Answer('http-404', '<html>Not Found</html>', 'HTTP 404 answer from: https://e107.org/releases.php');

		self::assertFalse($answer->succeeded());
		self::assertFalse($answer->refused());
		self::assertSame('<html>Not Found</html>', $answer->body());
		self::assertSame('http-404', $answer->reason());
		self::assertSame('HTTP 404 answer from: https://e107.org/releases.php', $answer->detail());
	}

	public function testARequestThatBroughtNothingBackHasNoBody()
	{
		$answer = new Answer('timeout', false, 'Curl error: 28, Operation timed out');

		self::assertFalse($answer->succeeded());
		self::assertSame('', $answer->body());
		self::assertSame('timeout', $answer->reason());
	}

	public function testAFailureTheTransportSaidNothingAboutHasNoDetail()
	{
		$answer = new Answer('failed', false, null);

		self::assertSame('failed', $answer->reason());
		self::assertSame('', $answer->detail());
	}

	public function testARefusalByTheTierIsNeitherASuccessNorAFailedRequest()
	{
		$answer = new Answer('tier');

		self::assertFalse($answer->succeeded());
		self::assertTrue($answer->refused());
		self::assertSame('', $answer->body());
		self::assertSame('tier', $answer->reason());
		self::assertSame('', $answer->detail());
	}
}
