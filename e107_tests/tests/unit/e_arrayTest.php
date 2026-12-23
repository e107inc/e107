<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_arrayTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;

		/** @var e_array */
		private $arrObj;

		protected function _before()
		{
			try
			{
				$this->arrObj = $this->make('e_array');
			}
			catch (Exception $e)
			{
				$this->fail("Couldn't load e_array object");
			}
		}


		private function getSitePrefExample()
		{
			$data = '
$data = array (
  \'email_password\' => \'$2y$10$IpizFx.gp5USl98SLXwwbeod3SYF3M3raAQX0y01ETexzoutvdyWW\',
);
';


			return (string) $data;
		}

		public function testUnserialize()
		{

			$src = codecept_data_dir()."unserializeTest.log";
			$stringFile_0 = file_get_contents($src);
			$actual = $this->arrObj->unserialize($stringFile_0);
			$this->assertArrayHasKey('email_password', $actual);


			// Check for legacy (corrupted) link-words preferences.
			$src = codecept_data_dir()."unserializeTest2.log";
			$stringFile_1 = file_get_contents($src);
			$actual = $this->arrObj->unserialize($stringFile_1);
			$this->assertArrayHasKey('lw_context_visibility', $actual);


			// Buggy value test -------.
			$string_1 = "\$data = array(
			\'buggy_array\' => \'some value\',
			);
			";

			$actual = $this->arrObj->unserialize($string_1);
			$this->assertArrayHasKey('buggy_array', $actual);


			// var_export format test with slashes ----
			$string_2 = "array(\'var_export\' => \'some value\',)";
			$actual = $this->arrObj->unserialize($string_2);
			$this->assertArrayHasKey('var_export', $actual);


			// var_export format test without slashes ----
			$string_3 = "array('var_export' => 'some value',)";
			$actual = $this->arrObj->unserialize($string_3);
			$this->assertArrayHasKey('var_export', $actual);


			// json value test.
			$string_4 = '{ "json": "some value" }';
			$actual = $this->arrObj->unserialize($string_4);
			$this->assertArrayHasKey('json', $actual);

			// case linkwords prefs.
			$string_5 = "array (
				'OLDDEFAULT' => '',
				'TITLE' => '',
				'SUMMARY' => 1,
				'BODY' => 1,
				'DESCRIPTION'=> 1,
				'USER_TITLE' => '',
				'USER_BODY' => 1,
				'LINKTEXT' => '',
				'RAWTEXT' => ''
			)";

			$actual = $this->arrObj->unserialize($string_5);
			$this->assertArrayHasKey('TITLE', $actual);


			$tests = array(
				0   => array(
						'string' => $this->getSitePrefExample(),
						'expected' => array('email_password' => '$2y$10$IpizFx.gp5USl98SLXwwbeod3SYF3M3raAQX0y01ETexzoutvdyWW' )
						),
				1   => array(
						'string' => "{\n    \"hello\": \"h\u00e9ll\u00f2 w\u00f2rld\"\n}",
						'expected' => array('hello'=>'héllò wòrld')
						),


			);

			foreach($tests as $var)
			{
				$result = $this->arrObj->unserialize($var['string']);
				$this->assertEquals($var['expected'], $result);
			}

			// test with already an array.

			$input = array('myarray'=>'myvalue');
			$result = $this->arrObj->unserialize($input);
			$this->assertSame($input, $result);
		}
		public function testSerialize()
		{

			$pref1      = array('hello'=>'world');
			$result1    = $this->arrObj->serialize($pref1);
			$expected1  = "array (\n  'hello' => 'world',\n)";
			$this->assertEquals($expected1,$result1);

			$pref2      = array();
			$result2    = $this->arrObj->serialize($pref2);
			$expected2  = null;
			$this->assertEquals($expected2,$result2);


			$pref3      = array();
			$result3    = $this->arrObj->serialize($pref3,true);
			$expected3  = null;
			$this->assertEquals($expected3,$result3);


			$pref4      = array();
			$result4    = $this->arrObj->serialize($pref4,'json');
			$expected4  = null;
			$this->assertEquals($expected4,$result4);

			$pref5      = array('hello'=>'world');
			$result5    = $this->arrObj->serialize($pref5,'json');
			$expected5  = "{\n    \"hello\": \"world\"\n}";
			$this->assertEquals($expected5,$result5);

			$pref6      = array('hello'=> mb_convert_encoding('héllò wòrld', 'ISO-8859-1'));
			$result6    = $this->arrObj->serialize($pref6,'json');
			$expected6  = "{\n    \"hello\": \"h\u00e9ll\u00f2 w\u00f2rld\"\n}";

			$this->assertEquals($expected6,$result6);

		}


		/**
		 * Security regression: CVE-2026-57859.
		 *
		 * e_array::unserialize() must not execute attacker-controlled PHP embedded in a
		 * stored "array(...)" value. A poisoned user_prefs column is second-order RCE
		 * through the former eval()-based reconstruction. This payload would set an
		 * environment variable if it executed; the safe parser must reject it and run
		 * nothing.
		 */
		public function testUnserializeDoesNotEvalPayload()
		{
			$canary = 'E107_CVE_2026_57859';
			putenv($canary);

			$payload = "array(0 => putenv('$canary=pwned'))";
			$result  = $this->arrObj->unserialize($payload);

			$executed = (getenv($canary) === 'pwned');
			putenv($canary);

			$this->assertFalse($executed, 'e_array::unserialize() executed attacker PHP via eval() (CVE-2026-57859)');
			$this->assertSame(array(), $result);
		}

		/**
		 * Security regression: CVE-2026-57859, live second-order path.
		 *
		 * A poisoned user_prefs column detonates via e_user_pref::load(), whose
		 * constructor deserializes the raw column value. Feeding it through the real
		 * e_user_model -> e_user_pref chain must not execute the payload.
		 */
		public function testUserPrefLoadDoesNotEvalPayload()
		{
			$canary = 'E107_CVE_2026_57859_USERPREF';
			putenv($canary);

			$payload = "array(0 => putenv('$canary=pwned'))";

			$user = new e_user_model(array('user_id' => 1, 'user_prefs' => $payload));
			new e_user_pref($user);

			$executed = (getenv($canary) === 'pwned');
			putenv($canary);

			$this->assertFalse($executed, 'e_user_pref::load() executed attacker user_prefs via eval() (CVE-2026-57859)');
		}

		/**
		 * BC: legitimate var_export() data must round-trip unchanged through the safe
		 * parser - nested arrays, int / negative-int keys, floats (incl. E notation),
		 * booleans, null, and strings carrying escaped quotes and backslashes.
		 */
		public function testUnserializeVarExportRoundTrip()
		{
			$original = array(
				'name'     => "O'Brien \\ friends",
				'count'    => 42,
				'balance'  => -3.5,
				'ratio'    => 2.5,
				'sci'      => 6.022E23,
				'active'   => true,
				'disabled' => false,
				'note'     => null,
				'empty'    => '',
				7          => 'seven',
				-1         => 'minus one',
				'nested'   => array(
					'a' => array('deep' => 'value'),
					'b' => array(1, 2, 3),
				),
			);

			$serialized = $this->arrObj->serialize($original);
			$this->assertSame($original, $this->arrObj->unserialize($serialized));
		}

		/**
		 * BC: the multi-token forms var_export() emits for edge-case scalars must
		 * round-trip through the safe parser rather than silently blank the whole
		 * array. Covers NUL bytes (rendered as 'a' . "\0" . 'b'), PHP_INT_MIN (an
		 * arithmetic expression as a value, an int-overflow literal as a key), and
		 * the non-finite floats INF / -INF / NAN.
		 */
		public function testUnserializeVarExportEdgeForms()
		{
			// NUL bytes in values and keys.
			$nul = array(
				'name'  => 'joe',
				'blob'  => "secret\0byte",
				'multi' => "a\0\0b",
				'lead'  => "\0x",
				"k\0y"  => 'nulkey',
			);
			$this->assertSame($nul, $this->arrObj->unserialize($this->arrObj->serialize($nul)));

			// PHP_INT_MIN as a value and as a key. -PHP_INT_MAX - 1 == PHP_INT_MIN and
			// is safe on PHP 5.6 (no PHP_INT_MIN constant).
			$intMin       = -PHP_INT_MAX - 1;
			$roundtripped = $this->arrObj->unserialize($this->arrObj->serialize(
				array('min' => $intMin, 'max' => PHP_INT_MAX, $intMin => 'minkey')
			));
			// As a key it round-trips to an int on every supported PHP: var_export emits
			// the overflow literal and PHP coerces the float key to int on array build.
			$this->assertSame('minkey', $roundtripped[$intMin]);
			$this->assertSame(PHP_INT_MAX, $roundtripped['max']);
			// As a value it equals PHP_INT_MIN. On PHP < 7.2 var_export emits the plain
			// overflow literal, which eval() and this parser both read back as a float
			// (matching the historical behaviour), so compare by value, not strict type.
			$this->assertEquals($intMin, $roundtripped['min']);

			// INF / -INF compare by identity.
			$inf = array('pos' => INF, 'neg' => -INF);
			$this->assertSame($inf, $this->arrObj->unserialize($this->arrObj->serialize($inf)));

			// NAN never compares equal, so verify it decoded to a NAN float.
			$nan = $this->arrObj->unserialize($this->arrObj->serialize(array('x' => NAN)));
			$this->assertTrue(isset($nan['x']) && is_float($nan['x']) && is_nan($nan['x']));
		}

		/**
		 * Security: malicious "array(...)" strings that embed executable PHP must fail
		 * closed (return an empty array), never execute, and never round-trip.
		 */
		public function testUnserializeRejectsCodeInjection()
		{
			$payloads = array(
				"array(0 => passthru('echo pwned'))",
				"array('x' => phpinfo())",
				'array(0 => $GLOBALS)',
				"array(PHP_INT_MAX => 1)",
				"array('a' => 1) + array('b' => 2)",
				"array(0 => (function(){ return 1; })())",
				"array(0 => `id`)",
			);

			foreach($payloads as $payload)
			{
				$this->assertSame(array(), $this->arrObj->unserialize($payload), 'Payload should fail closed: '.$payload);
			}
		}

		/**
		 * Rows with a value holding the text that an exported row is made of.
		 *
		 * @return array
		 */
		public function exportedTextProvider()
		{
			return array(
				'a list entry'                       => array(array('note' => "see 0 => 'x'", 'other' => 'kept')),
				'a map entry'                        => array(array('note' => "a' => 'b", 'other' => 'kept')),
				'a list entry after the largest key' => array(array(PHP_INT_MAX => 'last', 'note' => "0 => ', '")),
			);
		}

		/**
		 * @dataProvider exportedTextProvider
		 * @param array $row
		 */
		public function testARowWhoseValueHoldsExportedTextReadsBackWhole($row)
		{
			$this->assertSame($row, $this->arrObj->unserialize($this->arrObj->serialize($row)), 'exported');
			$this->assertSame($row, $this->arrObj->unserialize($this->arrObj->serialize($row, true)), 'exported with slashes');
			$this->assertSame($row, $this->arrObj->unserialize(serialize($row)), 'serialize()d');
		}

		public function testASlashedRowReadsBackWhateverItsValuesAre()
		{
			$row = array(5, 'x', true);

			$this->assertSame($row, $this->arrObj->unserialize($this->arrObj->serialize($row, true)));
		}

		/**
		 * Below PHP 8 the append warns and drops the entry rather than throwing, so the warning is caught here rather than by the suite's handler, which would throw it into the parser's own catch.
		 */
		public function testAnEntryWithNoIndexLeftToTakeFailsClosed()
		{
			$warnings = array();
			set_error_handler(function ($errno, $errstr) use (&$warnings)
			{
				$warnings[] = $errstr;

				return true;
			});

			try
			{
				$result = $this->arrObj->unserialize('array('.PHP_INT_MAX." => 'last', 'one more')");
			}
			finally
			{
				restore_error_handler();
			}

			$this->assertSame(array(), $warnings);
			$this->assertSame(array(), $result);
		}

		public function testACutShortRowIsNotReadWithItsSlashesStripped()
		{
			$row = var_export(array('a' => "x')"), true);

			$this->assertSame(array(), $this->arrObj->unserialize((string) substr($row, 0, -4)));
		}

		/**
		 * @dataProvider packedListProvider
		 */
		public function testAPackedListReadsAsItsEntries($list)
		{
			$this->assertSame($list, $this->arrObj->unserialize(serialize($list)));
		}

		public function packedListProvider()
		{
			$options = array('width' => 640, 'title' => "Tom's \\ \"two\"\nlines", 'ratio' => 0.75, 'on' => true, 'none' => null);

			return array(
				'ticks'               => array(array('Red', "O'Brien", '3 or more')),
				'400 ticks'           => array(array_map(function ($i) { return "Choice $i, \"it's\" one"; }, range(1, 400))),
				'lists within a list' => array(array('' => array(), 'a' => $options, 7 => array('b' => array($options, $options)))),
				'10,000 entries'      => array(array_fill(0, 10000, null)),
				'texts about lists'   => array(array('a:5000:{i:0;', 'k:s:900:"' => 's:900:"', 'O:8:"stdClass":0:{}', "\xC3\xBC\";a:70000:{")),
				'a long text'         => array(array(str_repeat('text ', 40000))),
				'NUL bytes'           => array(array("a\0b" => str_repeat("\0", 4000))),
			);
		}

		public function testEntriesThatShareAValueAllReadAsThatValue()
		{
			$text = str_repeat('text ', 2000);
			$list = array('first' => array($text, 1), 'last' => 2);
			$list['second'] = &$list['first'];
			$list['third'] = &$list['first'];

			$this->assertSame(
				array('first' => array($text, 1), 'last' => 2, 'second' => array($text, 1), 'third' => array($text, 1)),
				$this->arrObj->unserialize(serialize($list))
			);
		}

		public function testAShortTextThatStandsForManyThousandEntriesReadsAsAnEmptyList()
		{
			$list = array(array(1, 1));

			for ($i = 1; $i < 13; $i++)
			{
				$list[$i] = array(&$list[$i - 1], &$list[$i - 1]);
			}

			$this->assertSame(array(), $this->arrObj->unserialize(serialize($list)));
		}

		public function testEntriesThatShareALongTextOfNulBytesReadAsAnEmptyList()
		{
			$list = array(str_repeat("\0", 800));

			for ($i = 1; $i < 60; $i++)
			{
				$list[$i] = &$list[0];
			}

			$this->assertSame(array(), $this->arrObj->unserialize(serialize($list)));
		}

		/**
		 * @dataProvider shortListProvider
		 */
		public function testAListWithFewerEntriesThanItClaimsReadsAsFalseInLittleMemory($packed)
		{
			$peak = memory_get_peak_usage();

			$this->assertFalse($this->arrObj->unserialize($packed));
			$this->assertLessThan(16777216, memory_get_peak_usage() - $peak);
		}

		public function shortListProvider()
		{
			return array(
				'one list'   => array('a:4000000:{i:0;i:0;}'),
				'many lists' => array(str_repeat('a:4000:{i:0;', 400) . serialize(str_repeat('text ', 1000)) . str_repeat('}', 400)),
			);
		}

		/**
		 * @dataProvider listWithAnObjectProvider
		 */
		public function testAListWithAnObjectReadsAsAnEmptyListAndTheObjectIsNotBuilt($packed)
		{
			e_arrayTestCounted::$built = 0;

			$this->assertSame(array(), $this->arrObj->unserialize($packed));
			$this->assertSame(0, e_arrayTestCounted::$built);
		}

		public function listWithAnObjectProvider()
		{
			$object = 'O:18:"e_arrayTestCounted":0:{}';

			return array(
				'an entry'                   => array('a:2:{i:0;s:3:"Red";i:1;' . $object . '}'),
				'a list within a list'       => array('a:1:{s:1:"a";a:1:{i:5;a:1:{i:0;' . $object . '}}}'),
				'plus signs'                 => array('a:+1:{i:+0;O:+18:"e_arrayTestCounted":+0:{}}'),
				'an enum'                    => array('a:2:{i:0;s:3:"Red";i:1;E:11:"Suit:Hearts";}'),
				'one that unpacks itself'    => array('a:1:{i:0;C:17:"e_arrayTestPacked":2:{ok}}'),
				'after a text of brackets'   => array('a:2:{i:0;s:4:"";}}";i:1;' . $object . '}'),
				'under a key with brackets'  => array('a:1:{s:9:"s:1:"x";}";' . $object . '}'),
				'after a text of the same'   => array('a:2:{i:0;s:30:"' . $object . '";i:1;' . $object . '}'),
				'inside another object'      => array('a:1:{i:0;O:8:"stdClass":1:{s:1:"a";' . $object . '}}'),
				'after a shared value'       => array('a:3:{i:0;i:1;i:1;R:2;i:2;' . $object . '}'),
				'after a number'             => array('a:4:{i:0;d:-1.5E+25;i:1;d:INF;i:2;b:1;i:3;' . $object . '}'),
			);
		}

		public function testAListNestedUpToAHundredLevelsReadsAsItself()
		{
			$list = array('Red');

			for ($i = 1; $i < 100; $i++)
			{
				$list = array('in' => $list, 'beside' => $i);
			}

			$this->assertSame($list, $this->arrObj->unserialize(serialize($list)));
			$this->assertSame(array(), $this->arrObj->unserialize(serialize(array($list))));
		}

		public function testAListNestedAHundredThousandLevelsReadsAsAnEmptyList()
		{
			$php = "\$read = e107::unserialize(str_repeat('a:1:{i:0;', 100000).'N;'.str_repeat('}', 100000)); "
				."echo '@@', \$read === array() ? 'an empty list' : gettype(\$read), '@@';";

			$this->assertSame(array('an empty list'), $this->marksFromBootedCli($php, 1));
		}

		public function testAListThatHoldsItselfReadsAsAnEmptyListInLittleMemory()
		{
			$packed = 'a:900:{i:0;R:1;';

			for ($i = 1; $i < 900; $i++)
			{
				$packed .= "i:$i;N;";
			}

			$peak = memory_get_peak_usage();

			$this->assertSame(array(), $this->arrObj->unserialize($packed . '}'));
			$this->assertLessThan(33554432, memory_get_peak_usage() - $peak);
		}
	}

	class e_arrayTestCounted
	{
		public static $built = 0;

		public function __wakeup()
		{
			self::$built++;
		}
	}

	class e_arrayTestPacked implements Serializable
	{
		public function serialize()
		{
			return 'ok';
		}

		public function unserialize($packed)
		{
			e_arrayTestCounted::$built++;
		}

		public function __serialize()
		{
			return array();
		}

		public function __unserialize(array $entries)
		{
			e_arrayTestCounted::$built++;
		}
	}
