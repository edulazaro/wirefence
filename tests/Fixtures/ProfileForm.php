<?php

namespace EduLazaro\Wirefence\Tests\Fixtures;

use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A component with the property types a bot probes: text, a nullable number, an array a form
 * can legitimately fill, a locked id and one public method.
 */
class ProfileForm extends Component
{
    /** Text, the usual target. */
    public string $name = '';

    /** A nullable number. */
    public ?int $age = null;

    /** An array property, which a group of checkboxes fills legitimately. */
    public array $tags = [];

    /** Server-only, so a client must never change it. */
    #[Locked]
    public int $accountId = 7;

    /** Untyped, so nothing can be told from its type. */
    public $notes;

    /**
     * @return void
     */
    public function save(): void {}

    /**
     * The application's own bug: the TypeError a probe causes, raised by the component's code.
     *
     * @return void
     */
    public function breakOnPurpose(): void
    {
        $this->name = ['not', 'text'];
    }

    /**
     * @return string
     */
    public function render(): string
    {
        return '<div>{{ $name }}</div>';
    }
}
