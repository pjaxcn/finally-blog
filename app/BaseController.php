<?php
declare (strict_types = 1);

namespace app;

use think\App;
use think\facade\Db;
use think\facade\View;
use think\exception\ValidateException;
use think\Validate;

/**
 * 前台控制器基础类
 */
abstract class BaseController
{
    /** @var \think\Request */
    protected $request;

    /** @var App */
    protected $app;

    protected $batchValidate = false;

    protected $middleware = [];

    public function __construct(App $app)
    {
        $this->app     = $app;
        $this->request = $this->app->request;

        $this->initialize();
    }

    protected function initialize()
    {
        $user = current_user();

        // 笔记/文章数实时统计，不再缓存，避免发布后仍显示 0
        $statRows = Db::name('contents')
            ->where('status', 'publish')
            ->field('type, COUNT(*) AS c')
            ->group('type')
            ->select();
        $statMap = [];
        foreach ($statRows as $row) {
            $statMap[(string)$row['type']] = (int)$row['c'];
        }

        $stats = [
            'notes' => $statMap['note'] ?? 0,
            'posts' => $statMap['post'] ?? 0,
            'days'  => (function () {
                $ts = strtotime((string)site('site.start_date', '2024-03-01')) ?: strtotime('2024-03-01');
                return max(1, (int)ceil((time() - $ts) / 86400));
            })(),
        ];

        $owner = site_owner();

        $catCounts = [];
        foreach (Db::name('contents')->where('status', 'publish')->field('category_id,COUNT(*) AS c')->group('category_id')->select() as $row) {
            $catCounts[(int)$row['category_id']] = (int)$row['c'];
        }

        $navCategories = \app\model\Category::tree();

        $navPath = '/' . ltrim((string)$this->request->pathinfo(), '/');
        $navPath = rtrim($navPath, '/') ?: '/';

        foreach ($navCategories as &$topCat) {
            $sum = $catCounts[(int)$topCat['id']] ?? 0;
            foreach ($topCat['children'] as $child) {
                $sum += $catCounts[(int)$child['id']] ?? 0;
            }
            $topCat['count']  = $sum;
            $topCat['active'] = $navPath === '/' . $topCat['slug'];
        }
        unset($topCat);

        $navPages = \app\model\Page::nav();
        foreach ($navPages as &$navPage) {
            $navPage['active'] = $navPath === '/' . $navPage['slug'] . '.html'
                || $navPath === '/' . $navPage['slug'];
        }
        unset($navPage);

        $bottomTabs = bottom_tabs();
        $guestUser  = !current_user();
        foreach ($bottomTabs as &$tab) {
            // 「我的」未登录时指向登录页，但仍以 /me 判断高亮
            $tab['href'] = ($tab['url'] === '/me' && $guestUser) ? '/login' : $tab['url'];
        }
        unset($tab);

        View::assign([
            'keyword'        => '',
            'navPages'       => $navPages,
            'bottomTabs'     => $bottomTabs,
            'catCounts'      => $catCounts,
            'navPath'        => $navPath,
            'siteDomain'     => site('site.domain', (string)$this->request->host()),
            'siteGithub'     => site('site.social_github', ''),
            'siteMail'       => site('site.social_mail', ''),
            'siteFavicon'    => site('site.favicon', ''),
            'commentAudit'   => site('comment.audit', '1') === '1',
            'commentEnabled' => site('comment.enabled', '1') === '1',
            'urlMode'       => effective_url_mode(),
            'ownerName'       => (string)$owner['nickname'],
            'ownerInitial'    => mb_substr((string)$owner['nickname'], 0, 1, 'UTF-8'),
            'ownerAvatar'     => (string)$owner['avatar'],
            'ownerBio'        => trim((string)$owner['bio']) ?: site('seo.description', site('site.description', '')),
            'canSortNav'      => user_can('category.manage') || user_can('page.manage'),
            'canSortAside'    => user_can('setting.edit'),
            'registerEnabled' => site('user.register_enabled', '1') === '1',
            'qqEnabled'       => site('qq.enabled', '0') === '1'
                && site('qq.app_id', '') !== '' && site('qq.app_key', '') !== '',
            'wechatEnabled'   => site('wechat_login.enabled', '0') === '1'
                && ((site('wechat_login.app_id', '') !== '' && site('wechat_login.app_secret', '') !== '')
                    || (site('wechat_login.mp_app_id', '') !== '' && site('wechat_login.mp_app_secret', '') !== '')),
            'githubEnabled'   => site('github.enabled', '0') === '1'
                && site('github.client_id', '') !== '' && site('github.client_secret', '') !== '',
            'registerVerify'  => site('user.register_verify', '0') === '1',
            'uiShowViews'   => site('site.show_views', '1') === '1',
            'uiShowHeatmap' => site('site.show_heatmap', '1') === '1',
            'uiShowTopics'  => site('site.show_topics', '1') === '1',
            'perPage'       => per_page(),
            'seoDesc'        => site('seo.description', site('site.description', '')),
            'siteName'       => site('site.name', 'Finally'),
            'siteSubtitle'   => site('site.subtitle', ''),
            'siteDesc'       => site('seo.description', site('site.description', '')),
            'siteKeywords'   => site('seo.keywords', ''),
            'siteIcp'        => site('site.icp', ''),
            'siteCopyright'  => site('site.copyright', ''),
            'themeColor'     => site('site.theme_color', '#3366ff'),
            'themeDefault'   => site('site.theme_default', 'auto'),
            'seoTitle'       => site('seo.title', site('site.name', 'Finally')),
            'statCode'       => site('seo.stat_code', ''),
            'currentUser'    => $user,
            'canAccessAdmin' => $user && $user->canAccessAdmin(),
            'canEditContent' => user_can('content.edit'),
            'canDeleteContent' => user_can('content.delete'),
            'canPostNote'    => can_manage_notes(),
            'isPjax'         => is_pjax(),
            'navCategories'  => $navCategories,
            'hotTopics'      => \app\model\Topic::hot(8),
            'topicList'      => \app\model\Topic::hot(6),
            'statNotes'      => $stats['notes'],
            'statPosts'      => $stats['posts'],
            'statDays'       => $stats['days'],
            'csrfToken'      => csrf_token(),
        ]);
    }

    /**
     * 验证数据
     */
    protected function validate(array $data, string|array $validate, array $message = [], bool $batch = false)
    {
        if (is_array($validate)) {
            $v = new Validate();
            $v->rule($validate);
        } else {
            if (strpos($validate, '.')) {
                [$validate, $scene] = explode('.', $validate);
            }
            $class = false !== strpos($validate, '\\') ? $validate : $this->app->parseClass('validate', $validate);
            $v     = new $class();
            if (!empty($scene)) {
                $v->scene($scene);
            }
        }

        $v->message($message);

        if ($batch || $this->batchValidate) {
            $v->batch(true);
        }

        return $v->failException(true)->check($data);
    }

    /** 404 页面（直接返回响应，避免异常模板渲染问题） */
    protected function notFound()
    {
        return view('public/404', [], 404);
    }

    /** 简单分页数据 */
    protected function pager($paginator): array
    {
        $current = $paginator->currentPage();
        $last    = $paginator->lastPage();
        $pages   = [];
        $start   = max(1, $current - 2);
        $end     = min($last, $current + 2);
        for ($i = $start; $i <= $end; $i++) {
            $pages[] = $i;
        }
        $query = $this->request->get();
        unset($query['page']);

        return [
            'current' => $current,
            'last'    => $last,
            'total'   => $paginator->total(),
            'pages'   => $pages,
            'base'    => http_build_query($query),
            'hasPrev' => $current > 1,
            'hasNext' => $current < $last,
        ];
    }
}
