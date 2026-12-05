<?php

namespace App\Traits;

use Carbon\Carbon;

trait HasIndonesianDate
{
    protected static function bootHasIndonesianDate(): void
    {
        Carbon::setLocale('id');
    }

    protected function getDateColumn(): string
    {
        return property_exists($this, 'indonesianDateColumn')
            ? $this->indonesianDateColumn
            : 'created_at';
    }

    public function getWaktuLengkapAttribute(): ?string
    {
        $column = $this->getDateColumn();

        return $this->{$column}
            ? $this->{$column}->translatedFormat('l, d F Y | H:i')
            : null;
    }

    public function getWaktuAttribute(): ?string
    {
        $column = $this->getDateColumn();

        return $this->{$column}
            ? $this->{$column}->translatedFormat('l, d F Y')
            : null;
    }

    public function getTanggalJamAttribute(): ?string
    {
        $column = $this->getDateColumn();

        return $this->{$column}
            ? $this->{$column}->translatedFormat('d F Y | H:i')
            : null;
    }

    public function getTanggalAttribute(): ?string
    {
        $column = $this->getDateColumn();

        return $this->{$column}
            ? $this->{$column}->translatedFormat('d F Y')
            : null;
    }

    public function getJamAttribute(): ?string
    {
        $column = $this->getDateColumn();

        return $this->{$column}
            ? $this->{$column}->translatedFormat('H:i')
            : null;
    }
}
