<?php

namespace App\Modules\Community\Http\Controllers\Api;

use App\Enums\PostCategory;
use App\Enums\PostReactionType;
use App\Http\Controllers\Controller;
use App\Modules\Community\Logic\Api\PostLogic;
use Illuminate\Validation\Rule;

class PostController extends Controller
{
    public function list()
    {
        $this->verify(['category' => ['sometimes', Rule::in(PostCategory::ALL)], 'city' => 'sometimes|string|max:40', 'q' => 'sometimes|string|max:80', 'scope' => 'sometimes|in:mine,saved', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(PostLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(PostLogic::detail($this->verifyId($id)));
    }

    public function store()
    {
        $this->verify([
            'category' => ['required', Rule::in(PostCategory::ALL)],
            'title' => 'required|string|min:2|max:80', 'content' => 'required|string|max:5000',
            'city' => 'nullable|required_if:category,court|string|max:40',
            'court_name' => 'nullable|required_if:category,court|required_with:latitude,longitude|string|max:80',
            'address' => 'nullable|required_if:category,court|required_with:latitude,longitude|string|max:160',
            'latitude' => 'nullable|required_if:category,court|required_with:longitude|numeric|between:-85,85',
            'longitude' => 'nullable|required_if:category,court|required_with:latitude|numeric|between:-180,180',
            'images' => 'sometimes|array|max:6',
            'images.*' => 'required|file|image|mimes:jpeg,png,webp|max:5120|dimensions:max_width=8000,max_height=8000',
        ]);

        return $this->response(PostLogic::store($this->verifyData), '帖子发布成功', 201);
    }

    public function destroy($id)
    {
        PostLogic::destroy($this->verifyId($id));

        return $this->response();
    }

    public function comments($id)
    {
        $this->verify(['page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(PostLogic::comments($this->verifyId($id)));
    }

    public function comment($id)
    {
        $this->verify(['content' => 'required|string|max:500']);

        return $this->response(PostLogic::comment($this->verifyData, $this->verifyId($id)), '评论成功', 201);
    }

    public function destroyComment($id, $commentId)
    {
        PostLogic::destroyComment($this->verifyId($id), $this->verifyId($commentId));

        return $this->response();
    }

    public function like($id)
    {
        return $this->reaction($id, PostReactionType::LIKE);
    }

    public function favorite($id)
    {
        return $this->reaction($id, PostReactionType::FAVORITE);
    }

    private function reaction($id, string $type)
    {
        $this->verify(['active' => 'required|boolean']);

        return $this->response(PostLogic::reaction($this->verifyId($id), $type, (bool) $this->verifyData['active']));
    }

    public function image($id, $index)
    {
        return response()->file(PostLogic::image($this->verifyId($id), (int) $index), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300']);
    }
}
