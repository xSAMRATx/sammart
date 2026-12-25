<?php
namespace App\Http\Controllers\Api;
use App\Enums\UserRole;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
class AuthController extends ApiController
{
 public function register(Request $request): JsonResponse
 {
   $request->merge(['email'=>strtolower(trim((string)$request->input('email')))]);
   $data = $request->validate(['name'=>['required','string','max:100'],'email'=>['required','email','max:255','unique:users,email'],'password'=>['required','string','min:8','max:255','confirmed']]);
   $user = User::create([...$data,'role'=>UserRole::Customer]);
   return $this->ok(['user'=>new UserResource($user),'token'=>$user->createToken('sammart')->plainTextToken],'Registered',201);
 }
 public function login(Request $request): JsonResponse
 {
   $request->merge(['email'=>strtolower(trim((string)$request->input('email')))]);
   $data = $request->validate(['email'=>['required','email','max:255'],'password'=>['required','string','max:255']]);
   $user = User::query()->where('email',$data['email'])->first();
   if (!$user || !Hash::check($data['password'],$user->password)) {
     throw ValidationException::withMessages(['email'=>['Email or password is incorrect.']]);
   }
   return $this->ok(['user'=>new UserResource($user),'token'=>$user->createToken('sammart')->plainTextToken],'Logged in');
 }
 public function me(Request $request): JsonResponse { return $this->ok(new UserResource($request->user())); }
 public function logout(Request $request): JsonResponse
 {
   $request->user()->currentAccessToken()->delete();
   return $this->ok(null,'Logged out');
 }
}
