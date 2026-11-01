<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Nilai;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NilaiController extends Controller
{
    public function index(Request $request, Event $event)
    {
        return $event->registrations()
            ->where('status', 'lunas')
            ->when($request->subject_id, fn ($q, $id) => $q->where('subject_id', $id))
            ->with(['nilai:id,registration_id,nilai,rank', 'subject:id,nama'])
            ->orderBy('subject_id')
            ->orderBy('paid_at')
            ->get()
            ->map(fn ($r) => [
                'registration_id' => $r->id,
                'kode'            => $r->kode,
                'nama_lengkap'    => $r->nama_lengkap,
                'asal_sekolah'    => $r->asal_sekolah,
                'jenjang'         => $r->jenjang,
                'subject_id'      => $r->subject_id,
                'mata_pelajaran'  => $r->subject?->nama,
                'paid_at'         => $r->paid_at,
                'nilai'           => $r->nilai?->nilai,
                'rank'            => $r->nilai?->rank,
            ]);
    }

    // Input / ubah nilai satu peserta
    public function store(Request $request, Event $event)
    {
        $data = $request->validate([
            'registration_id' => ['required', 'integer'],
            'nilai'           => ['required', 'numeric', 'between:0,100'],
        ]);

        $reg = $event->registrations()
            ->where('status', 'lunas')
            ->findOrFail($data['registration_id']);

        $nilai = DB::transaction(function () use ($reg, $data, $request, $event) {
            $n = Nilai::updateOrCreate(
                ['registration_id' => $reg->id],
                ['nilai' => $data['nilai'], 'input_by' => $request->user()->id]
            );

            Nilai::whereHas('registration', fn ($q) => $q
                    ->where('event_id', $event->id)
                    ->where('subject_id', $reg->subject_id))
                ->update(['rank' => null]);

            return $n->fresh();
        });

        return response()->json($nilai);
    }

    // Hitung ranking SATU mata pelajaran: nilai tertinggi, lalu paid_at paling awal
    public function hitungRanking(Request $request, Event $event)
    {
        $data = $request->validate([
            'subject_id' => [
                'required', 'integer',
                Rule::exists('subjects', 'id')->where('event_id', $event->id),
            ],
        ]);

        $sid = $data['subject_id'];

        $lunas = $event->registrations()
            ->where('status', 'lunas')
            ->where('subject_id', $sid)
            ->count();

        $dinilai = Nilai::whereHas('registration', fn ($q) => $q
                ->where('event_id', $event->id)
                ->where('status', 'lunas')
                ->where('subject_id', $sid))
            ->count();

        if ($lunas === 0 || $dinilai < $lunas) {
            return response()->json([
                'message'       => 'Semua peserta lunas di mata pelajaran ini harus punya nilai dulu.',
                'belum_dinilai' => $lunas - $dinilai,
            ], 422);
        }

        DB::transaction(function () use ($event, $sid) {
            $ids = Nilai::query()
                ->join('event_registrations as r', 'r.id', '=', 'nilai.registration_id')
                ->where('r.event_id', $event->id)
                ->where('r.subject_id', $sid)
                ->where('r.status', 'lunas')
                ->orderByDesc('nilai.nilai')
                ->orderBy('r.paid_at')
                ->orderBy('r.id')
                ->pluck('nilai.id');

            foreach ($ids as $i => $id) {
                Nilai::whereKey($id)->update(['rank' => $i + 1]);
            }
        });

        return $this->index($request, $event);
    }
}
