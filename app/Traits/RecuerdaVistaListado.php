<?php

namespace App\Traits;

trait RecuerdaVistaListado
{
    public string $vista = 'tabla';

    public function mountRecuerdaVistaListado(): void
    {
        $this->vista = session()->get($this->claveVista(), 'tabla');
    }

    public function updatedVista(string $vista): void
    {
        if (! in_array($vista, ['tabla', 'tarjetas'], true)) {
            $this->vista = session()->get($this->claveVista(), 'tabla');

            return;
        }

        session()->put($this->claveVista(), $vista);
    }

    private function claveVista(): string
    {
        return static::CLAVE_LISTADO.'.vista.'.auth()->id();
    }
}
