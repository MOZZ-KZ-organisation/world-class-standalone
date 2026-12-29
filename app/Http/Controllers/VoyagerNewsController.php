<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use TCG\Voyager\Http\Controllers\VoyagerBaseController;
use Illuminate\Support\Facades\Storage;
use App\Models\NewsImage;
use App\Models\News;

class VoyagerNewsController extends VoyagerBaseController
{
    public function store(Request $request)
    {
        $news = new News();
        $news->fill($request->only([
            'title', 'body', 'tags'
        ]));
        if ($request->hasFile('video')) {
            $videoFile = $request->file('video');
            if (is_array($videoFile)) {
                $videoFile = $videoFile[0];
            }
            $videoPath = $videoFile->store('news_videos', 'public');
            $news->video = $videoPath;
        }
        $news->save();
        if ($request->hasFile('new_images')) {
            foreach ($request->file('new_images') as $image) {
                $path = $image->store('news', 'public');
                NewsImage::create([
                    'news_id' => $news->id,
                    'path' => $path
                ]);
            }
        }
        return redirect()
            ->route('voyager.news.index')
            ->with([
                'message'    => 'Новость успешно создана',
                'alert-type' => 'success',
            ]);
    }

    public function update(Request $request, $id)
    {
        $news = News::findOrFail($id);
        if ($request->hasFile('video')) {
            $videoFile = $request->file('video');
            if (is_array($videoFile)) {
                $videoFile = $videoFile[0];
            }
            $videoPath = $videoFile->store('news_videos', 'public');
            $news->video = $videoPath;
        }
        $news->fill($request->only(['title', 'body', 'tags']));
        $news->save();
        if ($request->hasFile('new_images')) {
            foreach ($request->file('new_images') as $image) {
                $path = $image->store('news', 'public');
                NewsImage::create([
                    'news_id' => $news->id,
                    'path' => $path
                ]);
            }
        }
        return redirect()
            ->route('voyager.news.index')
            ->with([
                'message'    => 'Новость успешно обновлена',
                'alert-type' => 'success',
            ]);
    }

    public function destroy(Request $request, $id)
    {
        $news = News::with('images')->findOrFail($id);
        foreach ($news->images as $image) {
            Storage::disk('public')->delete($image->path);
        }
        \DB::table('news_images')->where('news_id', $id)->delete();
        if ($news->video) {
            Storage::disk('public')->delete($news->video);
        }
        $news->delete();
        return redirect()
            ->route('voyager.news.index')
            ->with([
                'message'    => __('voyager::generic.successfully_deleted') . " {$this->getSlug($request)}",
                'alert-type' => 'success',
            ]);
    }
}
