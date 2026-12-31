<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves files from the private disk, only after a permission check.
 */
class PrivateFileController extends Controller
{
    /**
     * @param  'in'|'out'  $side
     */
    public function attendanceSelfie(Attendance $attendance, string $side): StreamedResponse
    {
        Gate::authorize('view', $attendance);

        $path = $side === 'in' ? $attendance->clock_in_selfie_path : $attendance->clock_out_selfie_path;

        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
