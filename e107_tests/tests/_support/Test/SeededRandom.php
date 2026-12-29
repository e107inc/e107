<?php
namespace Test;

/**
 * Made-up test input that is the same on every run and every PHP version, and leaves PHP's own random numbers alone.
 *
 * <code>
 * foreach(SeededRandom::cases(107, 500) as $case => $random)   // $case names the seed and the case, for the failure message
 * {
 * 	$hex = $random->hex(32);
 * }
 * </code>
 */
final class SeededRandom
{
	/** @var string */
	private $seed;

	/** @var int */
	private $draws = 0;

	/**
	 * @param string $seed
	 */
	private function __construct($seed)
	{
		$this->seed = $seed;
	}

	/**
	 * @param int $seed
	 * @param int $count
	 * @return \Generator|SeededRandom[] one source per case, keyed by a label such as 'seed 107, case 42'
	 */
	public static function cases($seed, $count)
	{
		for($case = 1; $case <= $count; $case++)
		{
			$label = 'seed '.$seed.', case '.$case;

			yield $label => new self($label);
		}
	}

	/**
	 * @param int $digits up to 32
	 * @return string lowercase hexadecimal
	 */
	public function hex($digits)
	{
		return (string) substr(md5($this->seed.', draw '.$this->draws++), 0, $digits);
	}

	/**
	 * @param int $min
	 * @param int $max inclusive, at most 0xfffffff above $min
	 * @return int
	 */
	public function number($min, $max)
	{
		return $min + hexdec($this->hex(7)) % ($max - $min + 1);
	}

	/**
	 * @param array $choices a list
	 * @return mixed one of them
	 */
	public function pick(array $choices)
	{
		return $choices[$this->number(0, count($choices) - 1)];
	}
}
