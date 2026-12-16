<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Model;

/**
 * The account that receives the forks.
 */
final class Target
{
    private function __construct(private string $login, private ?bool $organization, private bool $verified = true)
    {
    }

    /**
     * An existing account of either type, for commands that only read or sync forks there.
     */
    public static function account(string $login): self
    {
        return new self($login, null);
    }

    public static function organization(string $login): self
    {
        return new self($login, true);
    }

    public static function user(string $login): self
    {
        return new self($login, false);
    }

    /**
     * A target whose type could not be checked (dry run without a token).
     */
    public static function unverified(string $login): self
    {
        return new self($login, null, false);
    }

    public function login(): string
    {
        return $this->login;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    /**
     * The `organization` parameter of the forks API: the login for an organization, null for the user's own account.
     */
    public function organizationParameter(): ?string
    {
        return $this->organization === true ? $this->login : null;
    }

    public function repository(string $name): string
    {
        return $this->login . '/' . $name;
    }
}
