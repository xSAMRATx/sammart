<?php
namespace App\Http\Controllers\Api;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AddressController extends ApiController
{
 public function index(Request $request): JsonResponse
 {
   return $this->ok($request->user()->addresses()->orderByDesc('is_default')->latest()->get());
 }
 public function store(Request $request): JsonResponse
 {
   $data = $this->addressData($request);
   $address = DB::transaction(function() use ($request,$data) {
     if (!empty($data['is_default'])) $request->user()->addresses()->update(['is_default'=>false]);
     return $request->user()->addresses()->create($data);
   });
   return $this->ok($address,'Address saved',201);
 }
 public function update(Request $request, Address $address): JsonResponse
 {
   abort_unless($address->user_id === $request->user()->id,403);
   $data = $this->addressData($request);
   DB::transaction(function() use ($request,$address,$data) {
     if (!empty($data['is_default'])) {
       $request->user()->addresses()->whereKeyNot($address->id)->update(['is_default'=>false]);
     }
     $address->update($data);
   });
   return $this->ok($address->refresh(),'Address updated');
 }
 public function destroy(Request $request, Address $address): JsonResponse
 {
   abort_unless($address->user_id === $request->user()->id,403);
   $address->delete();
   return $this->ok(null,'Address deleted');
 }
 private function addressData(Request $request): array
 {
   return $request->validate(['name'=>['required','string','max:100'],'phone'=>['required','string','max:30'],
     'address'=>['required','string','max:500'],'city'=>['required','string','max:100'],'is_default'=>['nullable','boolean']]);
 }
}
