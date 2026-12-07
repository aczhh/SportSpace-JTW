<?php

namespace App\Http\Controllers;

use App\Models\Court;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CourtController extends Controller
{
    public function tampilHome(): View
    {
        $courts = Court::orderByDesc('created_at')->limit(4)->get();
        $sportCounts = Court::selectRaw('sport_type, COUNT(*) as total')
            ->groupBy('sport_type')
            ->pluck('total', 'sport_type')
            ->toArray();

        return view('customer.home', compact('courts', 'sportCounts'));
    }

    public function tampilDaftarLapangan(Request $request): View
    {
        $filterSport = trim((string) $request->query('sport', ''));
        $filterNama  = trim((string) $request->query('q', ''));

        $courts = Court::query()
            ->when($filterSport !== '', fn ($q) => $q->where('sport_type', $filterSport))
            ->when($filterNama !== '', fn ($q) => $q->where('name', 'LIKE', '%' . $filterNama . '%'))
            ->orderByDesc('created_at')
            ->get();

        $sportCounts = Court::selectRaw('sport_type, COUNT(*) as total')
            ->groupBy('sport_type')
            ->pluck('total', 'sport_type')
            ->toArray();

        return view('customer.courts', compact('courts', 'sportCounts', 'filterSport', 'filterNama'));
    }

    public function tampilDetailLapangan(Request $request): View|RedirectResponse
    {
        $id       = (int) $request->query('id', 0);
        $lapangan = Court::find($id);

        if (!$lapangan) {
            return redirect('/courts');
        }

        return view('customer.detail', compact('lapangan'));
    }
}
