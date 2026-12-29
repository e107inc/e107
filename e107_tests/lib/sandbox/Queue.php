<?php

namespace Sandbox;

/**
 * The suite's test files, heaviest first, handed out one sandbox's worth at a time to whichever worker is free.
 */
class Queue
{
	/** @var array<string,float> file => estimated seconds, heaviest first */
	private $weights;

	/** @var int */
	private $workers;

	/** @var array<string,string>|null */
	private $shares;

	/** @var float what a batch is worth at least */
	private $floor;

	/**
	 * @param array<string,float> $weights
	 * @param int $workers
	 * @param array<string,string>|null $shares by file, a value that the files that may share a batch have in common; null for a file per batch
	 */
	public function __construct(array $weights, $workers, $shares)
	{
		arsort($weights);
		$this->weights = $weights;
		$this->workers = $workers;
		$this->shares = $shares;
		$this->floor = array_sum($weights) / (4 * $workers);
	}

	/** @return bool */
	public function isEmpty()
	{
		return empty($this->weights);
	}

	/** @return int */
	public function count()
	{
		return count($this->weights);
	}

	/**
	 * The next batch: one file, or a share of what is left that shrinks towards a quarter of one worker's part as the run nears its end, so the workers finish together and few processes are started. A lone worker takes all that may share a batch.
	 *
	 * @return string[]
	 */
	public function next()
	{
		reset($this->weights);
		$first = key($this->weights);
		$target = $this->workers === 1 ? INF : max(array_sum($this->weights) / (2 * $this->workers), $this->floor);
		$batch = array();
		$sum = 0.0;
		foreach ($this->weights as $file => $weight)
		{
			if ($batch && ($this->shares === null || $sum >= $target))
			{
				break;
			}
			if ($this->shares === null || $this->shares[$file] === $this->shares[$first])
			{
				$sum += $weight;
				$batch[] = $file;
			}
		}
		$this->weights = array_diff_key($this->weights, array_flip($batch));

		return $batch;
	}
}
