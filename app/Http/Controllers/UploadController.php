<?php

namespace App\Http\Controllers;

use App\Exceptions\CvProblem;
use App\Http\Requests\UploadChunkRequest;
use App\Services\CvImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;

class UploadController extends Controller
{
    /** Receives one piece of a file. The last piece joins them and checks the result. */
    public function chunk(UploadChunkRequest $request, CvImportService $imports): JsonResponse
    {
        $dir = storage_path("app/private/chunks/{$request->user()->id}/{$request->validated('upload_id')}");
        File::ensureDirectoryExists($dir);
        $total = (int) $request->validated('total');
        $request->file('chunk')->move($dir, (string) (int) $request->validated('index'));

        if (count(File::files($dir)) < $total) {
            return response()->json(['done' => false]);
        }

        try {
            $joined = "$dir/joined";
            $out = fopen($joined, 'wb');
            for ($i = 0; $i < $total; $i++) {
                $in = fopen("$dir/$i", 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
            fclose($out);
            if (filesize($joined) !== (int) $request->validated('size')) {
                throw new CvProblem('The upload was incomplete. Please try this file again.');
            }
            $upload = $imports->stage($imports->draftFor($request->user()), $joined, $request->validated('name'));

            return response()->json(['done' => true, 'id' => $upload->id]);
        } catch (CvProblem $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
