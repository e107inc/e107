<?php


	class secure_imageTest extends \Codeception\Test\Unit
	{

		/** @var secure_image */
		protected $si;

		protected function _before()
		{

			try
			{
				$this->si = e107::getSecureImg();
			}

			catch(Exception $e)
			{
				$this->assertTrue(false, $e->getMessage());
			}

		}

		public function testCodeAndVerify()
		{
			$code = $this->si->create_code();

			$this->si->renderImage();
			$this->si->renderInput();

			$secret = $this->si->getSecret();

			$result = $this->si->invalidCode($code, $secret);
			$this->assertFalse($result);

			$code = $this->si->create_code(); // code above is destroyed upon successful match.
			$secret = $this->si->getSecret();
			$result = $this->si->verify_code($code, $secret);
			$this->assertTrue($result);

			$code = $this->si->create_code();
			$result = $this->si->invalidCode($code, 'bad code');
			$this->assertSame('Incorrect code entered.', $result);


			$result = $this->si->verify_code($code, 'bad code');
			$this->assertFalse($result);


		}

		public function testAnAnswerTwoRequestsReadAtOnceIsAcceptedOnce()
		{
			$code = $this->si->createCode();
			$secret = $this->si->getSecret();
			$session = e107::getSession('secureImage');
			$asBothRequestsReadIt = $session->get('secret');

			$this->assertTrue($this->si->verify_code($code, $secret));

			$session->set('secret', $asBothRequestsReadIt);

			$this->assertFalse($this->si->verify_code($code, $secret));
		}

		public function testAnAnswerCarriedToAnotherSessionIdIsAcceptedOnce()
		{
			$code = $this->si->createCode();
			$secret = $this->si->getSecret();
			$session = e107::getSession('secureImage');
			$asTheOtherIdReadIt = $session->get('secret');

			$this->assertTrue($this->si->verify_code($code, $secret));

			$this->assertTrue(session_regenerate_id());
			$session->set('secret', $asTheOtherIdReadIt);

			$this->assertFalse($this->si->verify_code($code, $secret));
		}

		public function testAnAnswerOlderThanItsClaimIsKeptIsRefused()
		{
			e107::getSession('secureImage')->set('secret', array('1000000000123456789' => 'ABCDE'));

			$this->assertFalse($this->si->verify_code('1000000000123456789', 'ABCDE'));
		}

		public function testAnsweringOneChallengeLeavesTheNextOneAnswerable()
		{
			$first = $this->si->createCode();
			$firstSecret = $this->si->getSecret();
			$next = $this->si->createCode();
			$nextSecret = $this->si->getSecret();

			$this->assertTrue($this->si->verify_code($first, $firstSecret));
			$this->assertTrue($this->si->verify_code($next, $nextSecret));
		}

		public function testAnAnswerThatCannotBeClaimedThrows()
		{
			$directory = e_CACHE_CONTENT.rtrim(secure_image::SPENT_DIRECTORY, '/');
			$aside = $directory.'-'.uniqid();

			if(is_dir($directory))
			{
				rename($directory, $aside);
			}

			touch($directory);

			try
			{
				$code = $this->si->createCode();
				$this->expectException(RuntimeException::class);
				$this->si->verify_code($code, $this->si->getSecret());
			}
			finally
			{
				unlink($directory);

				if(is_dir($aside))
				{
					rename($aside, $directory);
				}
			}
		}

	}
