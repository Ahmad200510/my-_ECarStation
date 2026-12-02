<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class EV_UserController extends Controller
{
public function register(Request $request){
$request->validate([
  'name'=>'required|string',
  'email'=>'required|email|unique:users,email',
  'phone'=>'required|string|unique:users,phone',
  'password'=>'required|string|min:6'
]);
$user = User::create([
  'name'=>$request->name,
  'email'=>$request->email,
  'phone'=>$request->phone,
  'password'=>Hash::make($request->password),
]);
return response()->json(['message'=>'User registered successfully','user'=>$user],201);
}

    public function login(Request $request){
$request->validate([
  'phone'=>'required|string',
  'password'=>'required|string'
]);
$user = User::where('phone',$request->phone)->first();
if(!$user|| !Hash::check($request->password,$user->password)){
  return response()->json(['message'=>'Invalid credentials'],401);
    }
    // if (!$user->phone_verified_at) {
    //     return response()->json(['message' => 'يرجى تفعيل رقم الهاتف عبر الـ OTP أولاً.'], 403);
    // }

    // if ($user->status !== 'active') {
    //     return response()->json(['message' => 'الحساب معطل أو محظور.'], 403);
    // }

    $token = $user->createToken('ev-user-token')->plainTextToken;

    return response()->json([
        'message' => 'Login successful',
        'user' => $user,
        'token' => $token
    ]);
}

public function logout(Request $request){
  $request->user()->currentAccessToken()->delete();
  return response()->json(['message'=>'Logged out successfully']);
}

}
