<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddressRequest;
use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        $addresses = Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->latest()
            ->get();

        return $this->success('Daftar alamat ditemukan.', ['addresses' => $addresses]);
    }

    public function store(AddressRequest $request)
    {
        $data = $request->validated();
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

            return $this->success('Alamat berhasil ditambahkan.', ['address' => $address], 201);
        });
    }

    public function update(AddressRequest $request, Address $address)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $address, $request) {
            if (! empty($data['is_default'])) {
                Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
            }
            $address->forceFill($data)->save();
        });

        return $this->success('Alamat berhasil diperbarui.', ['address' => $address->fresh()]);
    }

    public function destroy(AddressRequest $request, Address $address)
    {
        DB::transaction(function () use ($address, $request) {
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                Address::where('user_id', $request->user()->id)->latest()->first()
                    ?->forceFill(['is_default' => true])->save();
            }
        });

        return $this->success('Alamat dihapus.');
    }

    public function setDefault(AddressRequest $request, Address $address)
    {
        DB::transaction(function () use ($address, $request) {
            Address::where('user_id', $request->user()->id)->update(['is_default' => false]);
            $address->forceFill(['is_default' => true])->save();
        });

        return $this->success('Alamat utama berhasil diubah.', ['address' => $address->fresh()]);
    }
}
