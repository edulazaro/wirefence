<?php

namespace EduLazaro\Wirefence\Tests\Fixtures;

use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A component that takes a file, so Livewire's upload calls are its own.
 */
class AvatarForm extends Component
{
    use WithFileUploads;

    /** The picked file. */
    public $photo;

    /**
     * @return string
     */
    public function render(): string
    {
        return '<div><input type="file" wire:model="photo"></div>';
    }
}
