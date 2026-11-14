<?php

namespace EduLazaro\Wirefence;

/**
 * What gave a request away as tampered. The value is the key in `wirefence.signals`, where each
 * signal's threshold lives.
 */
enum Signal: string
{
    case TypeMismatch = 'type_mismatch';
    case LockedProperty = 'locked_property';
    case UnknownProperty = 'unknown_property';
    case UnknownMethod = 'unknown_method';
    case UploadProbe = 'upload_probe';

    /**
     * How many times an address may trip it within the window before it is blocked; 0 is off.
     *
     * @return int
     */
    public function threshold(): int
    {
        return (int) config("wirefence.signals.{$this->value}", 0);
    }
}
