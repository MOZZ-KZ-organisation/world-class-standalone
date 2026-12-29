<?php

namespace App\Http\Controllers;

use App\Models\Club;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LockerPriceDocumentController extends Controller
{
    public function myClubDocument(Request $request)
    {
        $request->validate([
            'gym_uid' => 'required|string',
        ]);
        $club = Club::where('uid', $request->gym_uid)->first();
        $document = $club?->lockerPriceDocuments()->first();
        if (!$document) {
            return response()->json(['message' => 'Документ не найден'], 404);
        }
        $files = json_decode($document->file_path, true);
        if (
            !$files ||
            !isset($files[0]['download_link'])
        ) {
            return response()->json([
                'message' => 'Неверный формат файла'
            ], 500);
        }
        return response()->json([
            'file_url' => url(Storage::url($files[0]['download_link']))
        ]);
    }
}
