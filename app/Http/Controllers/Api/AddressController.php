<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->latest()
            ->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $userId = $request->user()->id;

        return DB::transaction(function () use ($data, $userId) {
            $first = ! Address::where('user_id', $userId)->exists();
            $default = $first || ! empty($data['is_default']);

            if ($default) {
                Address::where('user_id', $userId)->update(['is_default' => false]);
            }

            $address = (new Address)->forceFill($data + ['user_id' => $userId]);
            $address->is_default = $default;
            $address->save();

            return response()->json($address, 201);
        });
    }

    public function update(Request $request, Address $address)
    {
        $this->own($request, $address);
        $data = $request->validate($this->rules());

        DB::transaction(function () use ($data, $address, $request) {
            if (! empty($data['is_default'])) {
                Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
            }
            $address->forceFill($data)->save();
        });

        return $address->fresh();
    }

    public function destroy(Request $request, Address $address)
    {
        $this->own($request, $address);

        DB::transaction(function () use ($address, $request) {
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                Address::where('user_id', $request->user()->id)->latest()->first()
                    ?->forceFill(['is_default' => true])->save();
            }
        });

        return response()->json(['message' => 'Alamat dihapus.']);
    }

    public function setDefault(Request $request, Address $address)
    {
        $this->own($request, $address);

        DB::transaction(function () use ($address, $request) {
            Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
            $address->forceFill(['is_default' => true])->save();
        });

        return $address->fresh();
    }

    private function own(Request $request, Address $address): void
    {
        abort_unless($address->user_id === $request->user()->id, 403);
    }

    private function rules(): array
    {
        return [
            'label'          => ['required', 'string', 'max:50'],
            'penerima'       => ['required', 'string', 'max:255'],
            'no_hp'          => ['required', 'string', 'max:20'],
            'provinsi'       => ['required', 'string', 'max:100'],
            'kota'           => ['required', 'string', 'max:100'],
            'kecamatan'      => ['required', 'string', 'max:100'],
            'kode_pos'       => ['required', 'string', 'max:10'],
            'alamat_lengkap' => ['required', 'string'],
            'is_default'     => ['sometimes', 'boolean'],
        ];
    }
}