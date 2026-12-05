<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Destino;
use App\Models\Paquete;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class DestinoController extends Controller
{
    /**
     * Listar y buscar destinos turísticos.
     */
    public function index(Request $request): View
    {
        $busqueda = trim((string) $request->query('q', ''));

        $consulta = Destino::query();

        if ($busqueda !== '') {
            $consulta->where(function ($q) use ($busqueda) {
                $q->where('nombre', 'like', "%{$busqueda}%")
                    ->orWhere('pais', 'like', "%{$busqueda}%")
                    ->orWhere('descripcion', 'like', "%{$busqueda}%");
            });
        }

        $destinos = $consulta->orderBy('nombre')
            ->paginate(10)
            ->withQueryString();

        // Contar paquetes por destino
        $totalDestinos = Destino::count();
        $totalPaises = Destino::distinct('pais')->count('pais');

        return view('admin.destinos.index', compact(
            'destinos',
            'busqueda',
            'totalDestinos',
            'totalPaises'
        ));
    }

    /**
     * Formulario para registrar un destino.
     */
    public function create(): View
    {
        return view('admin.destinos.create');
    }

    /**
     * Guardar el nuevo destino en la BD.
     */
    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validarDestino($request);

        Destino::create($datos);

        return redirect()
            ->route('admin.destinos.index')
            ->with('success', 'Destino turístico registrado correctamente.');
    }

    /**
     * Formulario de edición de un destino.
     */
    public function edit(Destino $destino): View
    {
        return view('admin.destinos.edit', compact('destino'));
    }

    /**
     * Guardar cambios en el destino.
     */
    public function update(Request $request, Destino $destino): RedirectResponse
    {
        $datos = $this->validarDestino($request, $destino);

        $destino->update($datos);

        return redirect()
            ->route('admin.destinos.index')
            ->with('success', 'Destino turístico actualizado correctamente.');
    }

    /**
     * Validar todos los campos de la tabla destinos para alta y edición.
     *
     * @return array<string, mixed>
     */
    private function validarDestino(Request $request, ?Destino $destino = null): array
    {
        if ($request->filled('codigo_iata')) {
            $request->merge([
                'codigo_iata' => strtoupper(trim((string) $request->input('codigo_iata'))),
            ]);
        }

        $nombreUnico = Rule::unique('destinos', 'nombre');
        $iataUnico = Rule::unique('destinos', 'codigo_iata');

        if ($destino !== null) {
            $nombreUnico->ignore($destino->id);
            $iataUnico->ignore($destino->id);
        }

        return $request->validate([
            'codigo_iata' => [
                'nullable',
                'string',
                'size:3',
                'regex:/^[A-Z]{3}$/',
                $iataUnico,
            ],
            'aeropuerto' => [
                'nullable',
                'string',
                'max:120',
            ],
            'nombre' => [
                'required',
                'string',
                'max:255',
                $nombreUnico,
            ],
            'pais' => [
                'required',
                'string',
                'max:255',
            ],
            'descripcion' => [
                'nullable',
                'string',
                'max:2000',
            ],
            'imagen' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);
    }

    /**
     * Eliminar un destino turístico.
     * Respeta la integridad referencial (Regla 4.3 de Tecsup).
     */
    
    public function destroy(Request $request, Destino $destino): RedirectResponse
    {
        // 1. Verificar paquetes asociados.
        $tienePaquetes = Paquete::where('destino', $destino->nombre)
            ->orWhere('destino_id', $destino->id)
            ->exists();

        if ($tienePaquetes) {
            return redirect()
                ->route('admin.destinos.index')
                ->with('error', 'No se puede eliminar este destino porque tiene paquetes turísticos asociados.');
        }

        // 2. Verificar vuelos asociados como origen o destino.
        $tieneVuelos = DB::table('vuelos')
            ->where('origen_id', $destino->id)
            ->orWhere('destino_id', $destino->id)
            ->exists();

        if ($tieneVuelos) {
            return redirect()
                ->route('admin.destinos.index')
                ->with('error', 'No se puede eliminar este destino porque tiene vuelos asociados.');
        }

        // 3. Verificar escalas de vuelos asociadas.
        $tieneEscalas = DB::table('vuelo_escalas')
            ->where('origen_destino_id', $destino->id)
            ->orWhere('llegada_destino_id', $destino->id)
            ->exists();

        if ($tieneEscalas) {
            return redirect()
                ->route('admin.destinos.index')
                ->with('error', 'No se puede eliminar este destino porque forma parte de una escala de vuelo.');
        }

        // 4. Eliminar únicamente si no tiene dependencias.
        try {
            $destino->delete();
        } catch (QueryException $e) {
            return redirect()
                ->route('admin.destinos.index')
                ->with('error', 'No se puede eliminar este destino debido a una restricción de la base de datos.');
        }

        return redirect()
            ->route('admin.destinos.index')
            ->with('success', 'Destino eliminado correctamente.');
    }

}
