<?php

namespace Sandbox;

/**
 * Runs the mount and file commands the sandboxes are made of.
 */
class Shell
{
	/**
	 * @param string $script run by sh -c
	 * @return string[] its output lines
	 */
	public function run($script)
	{
		exec('sh -c '.escapeshellarg($script).' 2>&1', $output, $status);
		if ($status !== 0)
		{
			throw new \RuntimeException("sandbox command failed ($status): $script\n".implode("\n", $output));
		}

		return $output;
	}

	/**
	 * @param string[] $words
	 * @return string $words as a shell reads them back
	 */
	public static function words(array $words)
	{
		return implode(' ', array_map(function ($word)
		{
			return preg_match('/^[\w.,:\/=@+-]+$/', $word) ? $word : escapeshellarg($word);
		}, $words));
	}
}
