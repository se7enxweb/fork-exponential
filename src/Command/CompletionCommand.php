<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\ExitCode;

/**
 * Prints a completion script for bash, zsh or fish. Commands and options are
 * written into the script; groups and repository names are asked from
 * `fork-exponential list` when completing, so they follow the installed list.
 */
final class CompletionCommand implements Command
{
    /**
     * @param array<string, list<string>> $commandOptions command name => its options, global ones included
     */
    public function __construct(private array $commandOptions, private Output $output)
    {
    }

    public function name(): string
    {
        return 'completion';
    }

    public function summary(): string
    {
        return 'Print a shell completion script (bash, zsh or fish)';
    }

    public function usage(): string
    {
        return 'completion <bash|zsh|fish>   e.g. eval "$(fork-exponential completion bash)"';
    }

    public function options(): array
    {
        return [];
    }

    public function execute(Input $input): int
    {
        $shell = $input->arguments()[0] ?? null;
        $commands = array_keys($this->commandOptions + ['completion' => [], 'help' => []]);
        switch ($shell) {
            case 'bash':
                $this->output->line($this->bash($commands));
                break;
            case 'zsh':
                $this->output->line("autoload -U +X bashcompinit && bashcompinit\n" . $this->bash($commands));
                break;
            case 'fish':
                $this->output->line($this->fish($commands));
                break;
            default:
                throw new UsageException('Name the shell: fork-exponential completion bash|zsh|fish');
        }

        return ExitCode::SUCCESS;
    }

    /**
     * @param list<string> $commands
     */
    private function bash(array $commands): string
    {
        $cases = '';
        foreach ($this->commandOptions as $command => $options) {
            $cases .= sprintf("        %s) opts=\"%s\" ;;\n", $command, implode(' ', array_map(static fn ($o) => '--' . $o, $options)));
        }

        return <<<BASH
# fork-exponential completion for bash
_fork_exponential() {
    local cur cmd opts
    cur="\${COMP_WORDS[COMP_CWORD]}"
    cmd="\${COMP_WORDS[1]}"
    if [ "\$COMP_CWORD" -eq 1 ]; then
        COMPREPLY=( \$(compgen -W "{$this->words($commands)}" -- "\$cur") )
        return
    fi
    case "\$cmd" in
{$cases}        completion) COMPREPLY=( \$(compgen -W "bash zsh fish" -- "\$cur") ); return ;;
        *) opts="" ;;
    esac
    case "\$cur" in
        --group=*)
            local groups
            groups=\$(fork-exponential list --groups 2>/dev/null)
            COMPREPLY=( \$(compgen -P "--group=" -W "\$groups" -- "\${cur#--group=}") ); return ;;
        -*)
            COMPREPLY=( \$(compgen -W "\$opts" -- "\$cur") ); return ;;
    esac
    COMPREPLY=( \$(compgen -W "\$(fork-exponential list --names 2>/dev/null)" -- "\$cur") )
}
complete -o default -F _fork_exponential fork-exponential
BASH;
    }

    /**
     * @param list<string> $commands
     */
    private function fish(array $commands): string
    {
        $lines = ['# fork-exponential completion for fish', 'complete -c fork-exponential -f'];
        $lines[] = sprintf("complete -c fork-exponential -n '__fish_use_subcommand' -a '%s'", $this->words($commands));
        foreach ($this->commandOptions as $command => $options) {
            foreach ($options as $option) {
                $lines[] = sprintf("complete -c fork-exponential -n '__fish_seen_subcommand_from %s' -l %s", $command, $option);
            }
        }
        foreach (['fork', 'sync', 'status'] as $command) {
            $lines[] = sprintf("complete -c fork-exponential -n '__fish_seen_subcommand_from %s' -a '(fork-exponential list --names 2>/dev/null)'", $command);
        }
        $lines[] = "complete -c fork-exponential -n '__fish_seen_subcommand_from completion' -a 'bash zsh fish'";

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $words
     */
    private function words(array $words): string
    {
        return implode(' ', $words);
    }
}
