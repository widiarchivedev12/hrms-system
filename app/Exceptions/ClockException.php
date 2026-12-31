<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A clock-in or clock-out that was refused. The message is shown to the employee as is.
 */
class ClockException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $requiresReason = false)
    {
        parent::__construct($message);
    }

    public static function notAWorkDay(): self
    {
        return new self('Hari ini bukan jadwal kerja Anda.');
    }

    public static function tooEarly(string $opensAt): self
    {
        return new self("Absen masuk baru dibuka pukul {$opensAt}.");
    }

    public static function shiftOver(): self
    {
        return new self('Shift Anda hari ini sudah selesai, jadi absen masuk sudah ditutup.');
    }

    public static function outsideArea(int $distanceMeters): self
    {
        return new self(
            "Anda berada sekitar {$distanceMeters} meter dari lokasi kerja. Tulis alasannya untuk tetap absen; HR akan memeriksanya.",
            requiresReason: true,
        );
    }

    public static function noWorkLocation(): self
    {
        return new self('Lokasi kerja belum diatur. Hubungi HR.');
    }

    public static function notClockedIn(): self
    {
        return new self('Anda belum absen masuk, atau waktu absen pulang sudah lewat.');
    }

    public static function alreadyClockedOut(): self
    {
        return new self('Anda sudah absen pulang.');
    }
}
