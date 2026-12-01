<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\NilaiRequest;
use App\Http\Requests\Admin\RankingRequest;
use App\Models\Event;
use App\Models\Nilai;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NilaiController extends Controller
{
    public function index(Request $request, Event $event)
    {
        $nilai = $event->registrations()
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

        if ($nilai->isEmpty()) {
            return $this->failed('Nilai tidak ditemukan.', 404);
        }

        return $this->success('Nilai ditemukan.', ['nilai' => $nilai]);
    }

    // Input / ubah nilai satu peserta
    public function store(NilaiRequest $request, Event $event)
    {
        $data = $request->validated();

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

        return $this->success('Nilai berhasil disimpan.', ['nilai' => $nilai]);
    }

    // Hitung ranking SATU mata pelajaran: nilai tertinggi, lalu paid_at paling awal
    public function hitungRanking(RankingRequest $request, Event $event)
    {
        $sid = $request->validated('subject_id');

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
            return $this->failed(
                'Semua peserta lunas di mata pelajaran ini harus punya nilai dulu.',
                422,
                ['belum_dinilai' => $lunas - $dinilai]
            );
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
