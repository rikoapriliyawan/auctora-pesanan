<?php

namespace App\Http\Middleware;

use App\Support\Problem;
use Closure;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateJwt
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $header = (string) $request->header('Authorization', '');

        if (! str_starts_with($header, 'Bearer ')) {
            return $this->tolak401($request, 'Token tidak ada', 'Sertakan header Authorization: Bearer <token>.');
        }

        try {
            $payload = JWT::decode(substr($header, 7), new Key((string) config('services.jwt.secret'), 'HS256'));
        } catch (ExpiredException $e) {
            return $this->tolak401($request, 'Token kedaluwarsa', 'Token sudah kedaluwarsa, silakan masuk kembali.');
        } catch (\Throwable $e) {
            return $this->tolak401($request, 'Token tidak valid', 'Token tidak dapat diverifikasi.');
        }

        $role = $payload->role ?? null;

        if ($roles !== [] && ! in_array($role, $roles, true)) {
            return Problem::buat($request, 'akses-ditolak', 'Akses ditolak', 403,
                'Role '.($role ?? 'tidak dikenal').' tidak berhak mengakses sumber daya ini.');
        }

        $request->attributes->set('pengguna', [
            'id' => $payload->sub ?? null,
            'username' => $payload->username ?? null,
            'role' => $role,
        ]);

        return $next($request);
    }

    private function tolak401(Request $request, string $title, string $detail): Response
    {
        return Problem::buat($request, 'tidak-terautentikasi', $title, 401, $detail)
            ->header('WWW-Authenticate', 'Bearer');
    }
}