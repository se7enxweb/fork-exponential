<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Model\Selection;

/**
 * Lets the user pick groups when --interactive is given without a selection.
 */
final class InteractiveSelection
{
    public function __construct(private Catalog $catalog, private Output $output, private Prompt $prompt)
    {
    }

    public function choose(Selection $selection): Selection
    {
        $groups = $this->catalog->groups();
        $this->output->line('Official repositories by group:');
        foreach ($groups as $i => $group) {
            $all = array_filter($this->catalog->all(), static fn ($r) => $r->group() === $group);
            $required = array_filter($all, static fn ($r) => $r->isRequired());
            $this->output->line(sprintf('  %2d) %-15s %3d repositories, %d required', $i + 1, $group, count($all), count($required)));
        }
        $this->output->line('   r) required only    a) all');

        while (true) {
            $answer = strtolower($this->prompt->ask('Select (numbers or names, comma-separated; add "r" for required only):'));
            $chosen = [];
            $all = false;
            $required = false;
            $valid = $answer !== '';
            foreach (array_filter(array_map('trim', explode(',', $answer)), static fn ($t) => $t !== '') as $token) {
                if ($token === 'a' || $token === 'all') {
                    $all = true;
                } elseif ($token === 'r' || $token === 'required') {
                    $required = true;
                } elseif (ctype_digit($token) && isset($groups[(int) $token - 1])) {
                    $chosen[] = $groups[(int) $token - 1];
                } elseif (in_array($token, $groups, true)) {
                    $chosen[] = $token;
                } else {
                    $this->output->line(sprintf('"%s" is not a group number or name.', $token));
                    $valid = false;
                }
            }
            if ($valid) {
                return $selection->with(array_values(array_unique($chosen)), $all, $required);
            }
        }
    }
}
