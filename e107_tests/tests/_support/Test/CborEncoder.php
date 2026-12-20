<?php
namespace Test;

/**
 * Test-side CBOR for the few shapes a passkey sends, written apart from the decoder under test.
 *
 * Lengths and arguments always take the shortest head.
 */
final class CborEncoder
{
	/**
	 * @param int $value
	 * @return string
	 */
	public static function integer($value)
	{
		return $value < 0 ? self::head(1, -1 - $value) : self::head(0, $value);
	}

	/**
	 * @param string $value
	 * @return string
	 */
	public static function bytes($value)
	{
		return self::head(2, strlen($value)) . $value;
	}

	/**
	 * @param string $value
	 * @return string
	 */
	public static function text($value)
	{
		return self::head(3, strlen($value)) . $value;
	}

	/**
	 * @param array<int|string, string> $entries encoded values, in order, keyed by an integer or a text key
	 * @return string
	 */
	public static function map(array $entries)
	{
		$encoded = self::head(5, count($entries));

		foreach($entries as $key => $value)
		{
			$encoded .= (is_int($key) ? self::integer($key) : self::text($key)) . $value;
		}

		return $encoded;
	}

	/**
	 * @param int $major
	 * @param int $argument
	 * @return string
	 */
	private static function head($major, $argument)
	{
		if($argument < 24)
		{
			return chr($major << 5 | $argument);
		}

		if($argument < 0x100)
		{
			return chr($major << 5 | 24) . chr($argument);
		}

		if($argument < 0x10000)
		{
			return chr($major << 5 | 25) . pack('n', $argument);
		}

		return chr($major << 5 | 26) . pack('N', $argument);
	}
}
