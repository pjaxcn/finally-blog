<?php

namespace app\controller;

use app\BaseController;
use app\model\Category;
use app\model\Comment;
use app\model\Content;
use app\model\Link;
use app\model\Page;
use app\model\Topic;
use think\facade\Db;
use think\facade\View;

class Index extends BaseController
{
    /** 首页笔记流 */
    public function index()
    {
        $type  = (string)$this->request->param('type', 'all');
        $query = Content::where('status', Content::STATUS_PUBLISH);
        if (in_array($type, ['note', 'post'], true)) {
            $query->where('type', $type);
        }

        $paginator = $query->order('is_top desc,published_at desc,id desc')
            ->paginate(['list_rows' => per_page(), 'query' => $this->request->get()]);

        $items = $this->decorate($paginator->items());

        View::assign([
            'type'      => $type,
            'items'     => $items,
            'pager'     => $this->pager($paginator),
            'heatmap'   => $this->heatmap(),
            'topicList' => Topic::hot(6),
            'sidebarModules' => sidebar_modules('home'),
            'sidebarContext' => 'home',
            'canSortAside'   => user_can('setting.edit'),
            'seoTitle'  => site('seo.title', site('site.name', 'Finally')),
        ]);

        return View::fetch('index/index');
    }

    /** 分类列表 */
    public function category(string $slug)
    {
        $category = Category::where('slug', $slug)->where('status', 1)->find();
        if (!$category) {
            return $this->notFound();
        }

        return $this->renderCategory($category);
    }

    /** 分类渲染 */
    private function renderCategory(Category $category)
    {
        $ids  = Category::descendantIds((int)$category->id);
        $sort = (string)$this->request->param('sort', 'latest');

        $query = Content::where('status', Content::STATUS_PUBLISH)->whereIn('category_id', $ids);
        $query = match ($sort) {
            'hot'      => $query->order('views desc,id desc'),
            'comments' => $query->order('comments desc,id desc'),
            default    => $query->order('is_top desc,published_at desc,id desc'),
        };

        $paginator = $query->paginate(['list_rows' => per_page(), 'query' => $this->request->get()]);

        View::assign([
            'category'  => $category,
            'children'  => Category::where('parent_id', $category->id)->where('status', 1)->order('sort asc')->select()->toArray(),
            'items'     => $this->decorate($paginator->items()),
            'pager'     => $this->pager($paginator),
            'sort'      => $sort,
            'total'     => $paginator->total(),
            'sidebarModules' => sidebar_modules('category'),
            'sidebarContext' => 'category',
            'canSortAside'   => user_can('setting.edit'),
            'heatmap'   => in_array('heatmap', sidebar_modules('category'), true) ? $this->heatmap() : [],
            'seoTitle'  => $category->name . ' · ' . site('site.name', 'Finally'),
            'seoDesc'   => $category->description ?: site('seo.description', ''),
        ]);

        return View::fetch('index/category');
    }

    /** 话题聚合 */
    public function topic(string $slug)
    {
        $topic = Topic::where('slug', $slug)->find();
        if (!$topic) {
            return $this->notFound();
        }

        $ids = Db::name('content_topic')->where('topic_id', $topic->id)->column('content_id');
        $paginator = Content::where('status', Content::STATUS_PUBLISH)
            ->whereIn('id', $ids ?: [0])
            ->order('published_at desc,id desc')
            ->paginate(['list_rows' => per_page(), 'query' => $this->request->get()]);

        View::assign([
            'topic'    => $topic,
            'items'    => $this->decorate($paginator->items()),
            'pager'    => $this->pager($paginator),
            'total'    => $paginator->total(),
            'seoTitle' => '#' . $topic->name . ' · ' . site('site.name', 'Finally'),
        ]);

        return View::fetch('index/topic');
    }

    /** 内容详情 */
    public function show(int $id)
    {
        // 统一 .html 后缀（兼容 /index.php?s=/1.html）
        $uri  = (string)$this->request->server('REQUEST_URI', '');
        $path = (string)parse_url($uri, PHP_URL_PATH);
        $s    = (string)($_GET['s'] ?? '');

        if (!str_ends_with($path, '.html') && !str_ends_with($s, '.html')) {
            $query = $this->request->get();
            unset($query['s']);

            $target = '/' . $id . '.html';

            // 兼容模式：走 index.php?s=/1.html
            if (site('site.url_mode', 'rewrite') === 'compat' && $s !== '') {
                $target = '/index.php?s=' . $target . ($query ? '&' . http_build_query($query) : '');
            } else {
                $target .= $query ? '?' . http_build_query($query) : '';
            }

            return redirect($target, 301);
        }

        $content = Content::find($id);
        $user    = current_user();

        if (!$content || $content->status === Content::STATUS_TRASH) {
            return $this->notFound();
        }
        $visible = $content->status === Content::STATUS_PUBLISH
            || ($user && (int)$content->author_id === (int)$user->id);
        if (!$visible) {
            return $this->notFound();
        }

        // 设置了「自定义链接」时，/id.html 统一 301 到 /slug.html
        if ($this->request->param('slug', '') === '' && trim((string)$content->slug) !== '') {
            $canonical = content_url($content);
            if ($canonical !== '/' . $id . '.html') {
                $query = $this->request->get();
                unset($query['s']);
                $target = $canonical;
                if (site('site.url_mode', 'rewrite') === 'compat' && $s !== '') {
                    $target = '/index.php?s=' . $canonical . ($query ? '&' . http_build_query($query) : '');
                } else {
                    $target .= $query ? '?' . http_build_query($query) : '';
                }

                return redirect($target, 301);
            }
        }

        // 浏览量 +1（同一 session 10 分钟内不重复计）
        $seen = session('viewed_' . $id);
        if (!$seen) {
            Db::name('contents')->where('id', $id)->inc('views')->update();
            $content->views = (int)$content->views + 1;
            session('viewed_' . $id, 1);
        }

        $topics = Db::name('content_topic')->alias('ct')
            ->join('topics t', 't.id = ct.topic_id')
            ->where('ct.content_id', $id)
            ->field('t.id,t.name,t.slug')
            ->select()
            ->toArray();

        $prev = Content::where('status', Content::STATUS_PUBLISH)
            ->where('published_at', '<', $content->published_at)
            ->order('published_at desc')->find();
        $next = Content::where('status', Content::STATUS_PUBLISH)
            ->where('published_at', '>', $content->published_at)
            ->order('published_at asc')->find();

        $related = Content::where('status', Content::STATUS_PUBLISH)
            ->where('id', '<>', $id)
            ->where('category_id', $content->category_id)
            ->order('views desc')->limit(3)->select()->toArray();

        $favored = $user ? Db::name('favorites')->where('user_id', $user->id)->where('content_id', $id)->count() > 0 : false;
        $liked   = $user ? Db::name('likes')->where('user_id', $user->id)->where('content_id', $id)->count() > 0 : false;

        $comments = Comment::approvedTree($id);

        $commentPerPage = max(1, (int)site('comment.per_page', '20'));
        // 主评论与子评论都计入分页
        $commentAll     = Comment::flatten($comments);
        $commentTotal   = count($commentAll);
        $commentPage    = max(1, (int)$this->request->param('page', 1));
        $commentLast    = max(1, (int)ceil($commentTotal / $commentPerPage));
        $commentPage    = min($commentPage, $commentLast);

        $commentList  = array_slice($commentAll, ($commentPage - 1) * $commentPerPage, $commentPerPage);
        $commentNum   = $commentTotal;
        $commentPager = [
            'current' => $commentPage,
            'last'    => $commentLast,
            'total'   => $commentTotal,
            'pages'   => range(max(1, $commentPage - 2), min($commentLast, $commentPage + 2)),
            'hasPrev' => $commentPage > 1,
            'hasNext' => $commentPage < $commentLast,
        ];

        // 目录（仅文章取二级标题）
        $bodyHtml = note_html((string)$content->content);

        $toc = [];
        if ($content->type === 'post') {
            preg_match_all('/^##\s+(.+)$/mu', (string)$content->content, $matches);
            $toc = $matches[1] ?? [];
        }

        $author        = $content->author;
        $displayTitle  = $content->title ?: excerpt_text($content->content, 40);
        $authorName    = $author && $author->nickname ? $author->nickname : 'Someone';
        $authorBio     = $author && $author->bio ? $author->bio : '这个人很懒，什么都没写。';
        $prevView      = $prev ? ['id' => $prev->id, 'url' => content_url($prev), 'title' => $prev->title ?: excerpt_text($prev->content, 24)] : null;
        $nextView      = $next ? ['id' => $next->id, 'url' => content_url($next), 'title' => $next->title ?: excerpt_text($next->content, 24)] : null;
        $contentModules = sidebar_modules('content');

        $relatedView   = array_map(function ($row) {
            return [
                'id'    => $row['id'],
                'url'   => content_url($row),
                'title' => $row['title'] ?: excerpt_text($row['content'], 20),
                'views' => $row['views'],
            ];
        }, $related);

        View::assign([
            'content'       => $content,
            'bodyHtml'      => $bodyHtml,
            'displayTitle'  => $displayTitle,
            'authorName'    => $authorName,
            'authorInitial' => mb_substr($authorName, 0, 1, 'UTF-8'),
            'authorBio'     => $authorBio,
            'toc'           => $toc,
            'topics'        => $topics,
            'prev'          => $prevView,
            'next'          => $nextView,
            'related'       => $relatedView,
            'contentModules'    => $contentModules,
            'contentModulesCsv' => implode(',', $contentModules),
            'canSortAside'      => user_can('setting.edit'),
            'comments'      => $comments,
            'commentList'   => $commentList,
            'commentNum'    => $commentNum,
            'commentPager'  => $commentPager,
            'favored'       => $favored,
            'liked'         => $liked,
            'seoTitle'      => $displayTitle . ' · ' . site('site.name', 'Finally'),
            'seoDesc'       => $content->excerpt ?: excerpt_text($content->content, 120),
        ]);

        return View::fetch('content/show');
    }

    /** 工具 / 附件下载 */
    public function downloadTool(int $id)
    {
        $file = Db::name('tool_files')->where('id', $id)->find();

        if (!$file) {
            return $this->notFound();
        }

        // 前台可见性 / 角色权限校验
        if (!tool_file_visible($file)) {
            return $this->notFound();
        }

        if ((string)$file['link_url'] !== '') {
            if (!preg_match('~^https?://~i', (string)$file['link_url'])) {
                return $this->notFound();
            }

            Db::name('tool_files')->where('id', $id)->inc('downloads')->update();

            return redirect($file['link_url'], 302);
        }

        $abs = public_path() . $file['path'];
        if (!is_file($abs)) {
            return $this->notFound();
        }

        Db::name('tool_files')->where('id', $id)->inc('downloads')->update();

        $fallback  = 'file-' . $id . '.' . ($file['ext'] ?: 'bin');
        $name      = $file['file_name'] ?: $fallback;
        $disposition = 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name);

        return response(file_get_contents($abs), 200, [
            'Content-Type'        => 'application/octet-stream',
            'Content-Length'      => (string)filesize($abs),
            'Content-Disposition' => $disposition,
        ]);
    }

    /** 归档 */
    public function archives()
    {
        return $this->renderArchives();
    }

    /** 归档渲染 */
    private function renderArchives(?Page $page = null)
    {
        // 归档只收录文章，笔记不进归档
        $rows = Content::where('status', Content::STATUS_PUBLISH)
            ->where('type', 'post')
            ->field('id,type,title,slug,cover,comments,views,published_at')
            ->order('published_at desc,id desc')
            ->select()
            ->toArray();

        $groups = [];
        foreach ($rows as $row) {
            $year = substr((string)$row['published_at'], 0, 4);
            $groups[$year][] = $row;
        }

        $title = $page ? $page->title : '文章归档';
        $desc  = $page ? (string)$page->seo_description : '按时间浏览全部内容。';

        View::assign([
            'page'      => $page,
            'pageTitle' => $title,
            'pageDesc'  => $desc,
            'groups'    => $groups,
            'total'     => count($rows),
            'sidebarModules' => sidebar_modules('page'),
            'sidebarContext' => 'page',
            'canSortAside'   => user_can('setting.edit'),
            'heatmap'   => $this->heatmap(),
            'seoTitle'  => ($page && $page->seo_title ? $page->seo_title : $title) . ' · ' . site('site.name', 'Finally'),
            'seoDesc'   => $desc,
        ]);

        return View::fetch('index/archives');
    }

    /** 独立页面 */
    public function page(string $slug)
    {
        $uri  = (string)$this->request->server('REQUEST_URI', '');
        $path = (string)parse_url($uri, PHP_URL_PATH);
        $s    = (string)($_GET['s'] ?? '');
        $isHtml = str_ends_with($path, '.html') || str_ends_with($s, '.html');

        $page = Page::findBySlug($slug);
        if (!$page) {
            // 文章「自定义链接」：/slug.html
            $post = Content::where('slug', $slug)->where('status', '<>', Content::STATUS_TRASH)->find();
            if ($post) {
                if (!$isHtml) {
                    $query  = $this->request->get();
                    unset($query['s']);
                    $target = content_url($post);

                    if (site('site.url_mode', 'rewrite') === 'compat' && $s !== '') {
                        $target = '/index.php?s=' . $target . ($query ? '&' . http_build_query($query) : '');
                    } else {
                        $target .= $query ? '?' . http_build_query($query) : '';
                    }

                    return redirect($target, 301);
                }

                return $this->show((int)$post->id);
            }

            // 页面优先，其次匹配分类（分类地址不带 .html）
            $category = Category::where('slug', $slug)->where('status', 1)->find();
            if ($category) {
                if ($isHtml) {
                    return redirect('/' . rawurlencode($slug), 301);
                }
                return $this->renderCategory($category);
            }
            return $this->notFound();
        }

        // 独立页面统一 .html 后缀
        if (!$isHtml) {
            $query  = $this->request->get();
            unset($query['s']);
            $target = '/' . rawurlencode($slug) . '.html';

            if (site('site.url_mode', 'rewrite') === 'compat' && $s !== '') {
                $target = '/index.php?s=' . $target . ($query ? '&' . http_build_query($query) : '');
            } else {
                $target .= $query ? '?' . http_build_query($query) : '';
            }

            return redirect($target, 301);
        }
        Db::name('pages')->where('id', $page->id)->inc('views')->update();

        // 功能型页面复用各自渲染器
        switch ($page->template) {
            case 'archives':
                return $this->renderArchives($page);
            case 'links':
                return $this->renderLinks($page);
            case 'tools':
                return $this->renderTools($page);
            case 'about':
                View::assign([
                    'page'        => $page,
                    'aboutSkills' => array_values(array_filter(array_map('trim', explode(',', (string)$page->skills)))),
                    'sidebarModules' => sidebar_modules('page'),
                    'sidebarContext' => 'page',
                    'canSortAside'   => user_can('setting.edit'),
                    'seoTitle' => ($page->seo_title ?: $page->title) . ' · ' . site('site.name', 'Finally'),
                    'seoDesc'  => $page->seo_description ?: excerpt_text($page->content, 120),
                ]);
                return View::fetch('page/about');
            default:
                View::assign([
                    'page'        => $page,
                    'aboutSkills' => array_values(array_filter(array_map('trim', explode(',', (string)$page->skills)))),
                    'sidebarModules' => sidebar_modules('page'),
                    'sidebarContext' => 'page',
                    'canSortAside'   => user_can('setting.edit'),
                    'seoTitle' => ($page->seo_title ?: $page->title) . ' · ' . site('site.name', 'Finally'),
                    'seoDesc'  => $page->seo_description ?: excerpt_text($page->content, 120),
                ]);
                return View::fetch('page/show');
        }
    }

    /** 友情链接 */
    /** 友情链接 */
    public function links()
    {
        return $this->renderLinks();
    }

    /** 工具下载页渲染 */
    private function renderTools(Page $page)
    {
        $perPage = max(1, min(50, (int)site('tool.per_page', '10')));

        $query = Db::name('tool_files');

        // 超管看全部；其他人按「前台可见」+ 各自角色权限过滤
        if (!user_is_super()) {
            $map  = ['editor' => 'role_editor', 'author' => 'role_author', 'member' => 'role_member'];
            $col  = $map[current_role_slug()] ?? '';

            $query->where(function ($q) use ($col) {
                $q->where('front_visible', 1);

                if ($col !== '') {
                    $q->whereOr($col, 1);
                }
            });
        }

        $paginator = $query->order('id desc')
            ->paginate(['list_rows' => $perPage, 'query' => $this->request->get()]);

        $tools = [];
        foreach ($paginator->items() as $row) {
            $row = (array)$row;
            $row['is_link'] = (string)$row['link_url'] !== '';
            $size = (int)$row['size'];
            $row['size_text'] = $row['is_link'] ? '外链' : ($size >= 1048576
                ? round($size / 1048576, 1) . ' MB'
                : ($size >= 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B'));
            $tools[] = $row;
        }

        View::assign([
            'page'      => $page,
            'pageTitle' => $page->title,
            'pageDesc'  => excerpt_text((string)$page->content, 120) ?: $page->seo_description,
            'tools'     => $tools,
            'pager'     => $this->pager($paginator),
            'sidebarModules' => sidebar_modules('page'),
            'sidebarContext' => 'page',
            'canSortAside'   => user_can('setting.edit'),
            'seoTitle'  => ($page->seo_title ?: $page->title) . ' · ' . site('site.name', 'Finally'),
            'seoDesc'   => $page->seo_description ?: '工具与附件下载',
        ]);

        return View::fetch('page/tools');
    }

    /** 友链渲染 */
    private function renderLinks(?Page $page = null)
    {
        $title = $page ? $page->title : '友情链接';
        $desc  = $page ? (string)$page->seo_description : '这里是一些我常去、也愿意推荐给你的站点。';

        View::assign([
            'page'      => $page,
            'pageTitle' => $title,
            'pageDesc'  => $desc,
            'pageContent' => $page ? (string)$page->content : '',
            'linkApplyEnabled' => site('link.apply_enabled', '1') === '1',
            'links'     => Link::visibleList(),
            'sidebarModules' => sidebar_modules('page'),
            'sidebarContext' => 'page',
            'canSortAside'   => user_can('setting.edit'),
            'seoTitle'  => ($page && $page->seo_title ? $page->seo_title : $title) . ' · ' . site('site.name', 'Finally'),
            'seoDesc'   => $desc,
        ]);

        return View::fetch('page/links');
    }

    /** 搜索 */
    public function search()
    {
        $keyword = trim((string)$this->request->param('q', ''));
        $items   = [];
        $pager   = null;

        if ($keyword !== '') {
            $like      = '%' . $keyword . '%';
            $paginator = Content::where('status', Content::STATUS_PUBLISH)
                ->where(function ($query) use ($like) {
                    $query->whereLike('title', $like)
                        ->whereOr('excerpt', 'like', $like)
                        ->whereOr('content', 'like', $like);
                })
                ->order('published_at desc,id desc')
                ->paginate(['list_rows' => per_page(), 'query' => $this->request->get()]);
            $items = $this->decorate($paginator->items());
            $pager = $this->pager($paginator);
        }

        View::assign([
            'keyword'  => $keyword,
            'items'    => $items,
            'pager'    => $pager,
            'seoTitle' => ($keyword !== '' ? $keyword . ' 的搜索结果' : '搜索') . ' · ' . site('site.name', 'Finally'),
        ]);

        return View::fetch('index/search');
    }

    /** 404 兜底 */
    public function notFoundPage()
    {
        return $this->notFound();
    }

    /** RSS 订阅 */
    public function feed()
    {
        $domain = site('site.domain', (string)$this->request->host());
        $rows   = Content::where('status', Content::STATUS_PUBLISH)
            ->order('published_at desc')
            ->limit(20)
            ->select();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<rss version="2.0"><channel>';
        $xml .= '<title>' . e(site('site.name', 'Finally')) . '</title>';
        $xml .= '<link>https://' . e($domain) . '/</link>';
        $xml .= '<description>' . e(site('seo.description', site('site.description', ''))) . '</description>';
        $xml .= '<language>zh-CN</language>';
        $xml .= '<lastBuildDate>' . date('r') . '</lastBuildDate>';

        foreach ($rows as $row) {
            $link  = 'https://' . $domain . content_url($row);
            $title = $row->title ?: excerpt_text($row->content, 40);
            $xml  .= '<item>';
            $xml  .= '<title>' . e($title) . '</title>';
            $xml  .= '<link>' . $link . '</link>';
            $xml  .= '<guid isPermaLink="true">' . $link . '</guid>';
            $xml  .= '<pubDate>' . date('r', strtotime((string)$row->published_at ?: 'now')) . '</pubDate>';
            $xml  .= '<description>' . e(excerpt_text($row->content, 200)) . '</description>';
            $xml  .= '</item>';
        }

        $xml .= '</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=utf-8']);
    }

    /** 站点地图 */
    public function sitemap()
    {
        $domain = site('site.domain', (string)$this->request->host());
        $urls   = [
            ['loc' => 'https://' . $domain . '/', 'priority' => '1.0'],
        ];

        foreach (Category::where('status', 1)->select() as $category) {
            $urls[] = ['loc' => 'https://' . $domain . '/' . $category->slug, 'priority' => '0.7'];
        }
        foreach (Page::where('status', 'publish')->select() as $page) {
            $urls[] = ['loc' => 'https://' . $domain . '/' . $page->slug . '.html', 'priority' => '0.5'];
        }
        foreach (Content::where('status', Content::STATUS_PUBLISH)->order('published_at desc')->select() as $row) {
            $urls[] = [
                'loc'     => 'https://' . $domain . content_url($row),
                'lastmod' => date('Y-m-d', strtotime((string)$row->update_time ?: 'now')),
                'priority' => '0.8',
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $item) {
            $xml .= '<url><loc>' . e($item['loc']) . '</loc>';
            if (!empty($item['lastmod'])) {
                $xml .= '<lastmod>' . $item['lastmod'] . '</lastmod>';
            }
            $xml .= '<priority>' . ($item['priority'] ?? '0.5') . '</priority></url>';
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** 内容列表补充话题与配图信息 */
    private function decorate(array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $rows = [];
        foreach ($items as $item) {
            $rows[] = $item instanceof Content ? $item->toArray() : (array)$item;
        }

        $ids = array_column($rows, 'id');
        $topics = [];
        if ($ids) {
            $links = Db::name('content_topic')->alias('ct')
                ->join('topics t', 't.id = ct.topic_id')
                ->whereIn('ct.content_id', $ids)
                ->field('ct.content_id,t.name,t.slug')
                ->select()
                ->toArray();
            foreach ($links as $link) {
                $topics[$link['content_id']][] = $link;
            }
        }

        $authorIds = array_unique(array_column($rows, 'author_id'));
        $authors   = $authorIds
            ? Db::name('users')->whereIn('id', $authorIds)->column('nickname', 'id')
            : [];

        $categoryIds = array_unique(array_filter(array_column($rows, 'category_id')));
        $categories  = $categoryIds
            ? Db::name('categories')->whereIn('id', $categoryIds)->column('name', 'id')
            : [];

        // 当前用户已点赞的内容
        $likedIds = [];
        $user     = current_user();
        if ($user && $ids) {
            $likedIds = Db::name('likes')->where('user_id', $user->id)->whereIn('content_id', $ids)->column('content_id');
            $likedIds = array_map('intval', $likedIds);
        }

        foreach ($rows as &$row) {
            $row['liked']    = in_array((int)$row['id'], $likedIds, true);
            $row['topics']   = $topics[$row['id']] ?? [];
            $row['content']  = (string)($row['content'] ?? '');
            $plain = strip_topics($row['content']);
            // 笔记正文：话题就地变成行内标签，emoji / 文字 / 话题可以混排
            $row['body_html'] = $row['type'] === 'post' ? '' : note_html($row['content']);
            $row['display_title'] = $row['title'] !== '' ? $row['title'] : excerpt_text($plain !== '' ? $plain : $row['content'], 40);
            $row['excerpt'] = strip_topics((string)$row['excerpt']);
            $row['author_nick']   = $authors[$row['author_id']] ?? 'Someone';
            $row['initial']       = mb_substr($row['author_nick'], 0, 1, 'UTF-8');
            $row['category_name'] = $categories[$row['category_id']] ?? '';
            // 卡片「更多」菜单的权限：笔记只有超级管理员可管；文章按归属判断
            $isNote            = $row['type'] === 'note';
            $row['can_edit']   = $isNote ? can_manage_notes() : can_manage_content((int)$row['author_id'], 'edit');
            $row['can_delete'] = $isNote ? can_manage_notes() : can_manage_content((int)$row['author_id'], 'delete');
            // 有图且有封面、且正文未内嵌图片时，卡片展示封面
            $row['show_cover'] = $row['type'] === 'note'
                && $row['cover'] !== ''
                && !str_contains((string)$row['content'], '![');
        }
        return $rows;
    }

    /** 近 14 周发布热力图 */
    private function heatmap(): array
    {
        $start = date('Y-m-d', strtotime('-97 days'));
        $rows  = Db::name('contents')
            ->where('status', Content::STATUS_PUBLISH)
            ->where('published_at', '>=', $start . ' 00:00:00')
            ->field("DATE(published_at) AS d,COUNT(*) AS c")
            ->group('d')
            ->select()
            ->toArray();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['d']] = (int)$row['c'];
        }

        $cells = [];
        for ($i = 97; $i >= 0; $i--) {
            $date  = date('Y-m-d', strtotime('-' . $i . ' days'));
            $count = $counts[$date] ?? 0;
            $cells[] = [
                'date'  => $date,
                'count' => $count,
                'level' => $count === 0 ? 0 : ($count < 2 ? 1 : ($count < 4 ? 2 : 3)),
            ];
        }
        return $cells;
    }
}
