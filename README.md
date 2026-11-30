# Finally Blog

**版本 1.8.5** · PHP 8.1+ · ThinkPHP 8 · **无需 Composer**

一个轻量的个人博客系统：文章 + 笔记混排，前后台一体。代码即部署，解压即用。

---

## 特性

### 前台

| 功能 | 说明 |
|---|---|
| 文章 + 笔记 | 文章带标题、封面、分类、话题、独立详情页；笔记是短内容，首页直接发布 |
| Pjax 翻页 | 无刷新切换页面，滚动位置与导航高亮自动同步 |
| Markdown | 标题、代码块、引用、列表、表格、图片；二级标题自动生成目录锚点 |
| 目录跳转 | 点击目录平滑滚动，标题与左右侧边栏顶边对齐，滚动时卡片上沿保持圆角 |
| 话题 | `#话题` 就地渲染成行内标签，支持 emoji（如 `#😀话题`），可与文字混排 |
| 表情面板 | 写笔记内置 140 个常用 emoji，点选即插入光标处 |
| 登录方式 | 账号密码 / QQ / 微信 / GitHub，第三方登录需先在个人中心绑定 |
| 主题 | 浅色 / 深色 / 跟随系统，悬浮按钮一键切换 |
| 其它 | 点赞、收藏、评论、RSS `/feed`、站点地图 `/sitemap.xml`、全文搜索 |

### 后台

| 模块 | 说明 |
|---|---|
| 内容 | 文章 / 笔记增删改查、草稿、置顶、分类、话题、自动保存 |
| 媒体 | 图片上传、粘贴上传、拖拽排序、复制地址 |
| 评论 | 审核、回复、敏感词、频率限制 |
| 用户 | 角色权限（超级管理员 / 副站长 / 作者 / 注册用户）、第三方绑定解绑 |
| 页面 | 独立页面管理、导航开关、拖拽排序 |
| 站点设置 | 基本信息、外观、内容显示、评论、第三方登录、通知、SEO、存储与备份、程序更新 |
| 系统 | 数据库备份 / 恢复、运行日志、上传体积限制 |

### 链接方式（三种，可随时切换）

| 模式 | 地址形态 | 适用 |
|---|---|---|
| **自动（推荐）** | 自动判断 | 伪静态可用就用 `/archives`，不可用自动退回 `/index.php?s=/archives` |
| 伪静态 | `/archives`、`/1.html` | 已配置 Nginx / Apache 重写 |
| 兼容模式 | `/index.php?s=/archives` | **完全不需要伪静态**，装好即用 |

> 新装默认是「自动」，即使不配伪静态，前后台也能正常使用。

---

## 环境要求

- PHP **8.1+**，扩展：`pdo_mysql`、`mbstring`、`curl`、`fileinfo`、`gd`
- MySQL **5.7+** / MariaDB 10.3+
- Web 服务器：Nginx 或 Apache，**站点根目录指向 `public/`**
- 不需要 Composer（`vendor/` 已内置）

---

## 安装

### 1. 下载安装包

**方式一（推荐）：Releases**

👉 https://github.com/pjaxcn/finally-blog/releases/latest

**方式二：仓库内 `dist/` 目录**

```
dist/finally-blog-install-1.8.5.tar.gz    约 805 KB
SHA256: 8225f767fd9e006bd2ce60f9fd6b97f5bd055ba8e42a739c5e8828c0a5dfeae1
```

### 2. 解压到站点目录

```sh
mkdir -p /www/wwwroot/blog
tar -xzf finally-blog-install-1.0.0.tar.gz -C /www/wwwroot/blog
```

解压后目录直接是 `app/ config/ public/ ...`，**没有外层目录**。
包内 `runtime/` 与 `public/storage/` 权限为 777，安装器会自动补建子目录并调成 775。

### 3. 指向 public/

- Nginx：`root /www/wwwroot/blog/public;`
- Apache：`DocumentRoot "/www/wwwroot/blog/public"`，并确保 `AllowOverride All`
- 宝塔：站点目录选 `.../blog/public`

> 指错目录是最常见的坑：如果 `/admin` 或 `/index.php` 都 404，先检查这里。

### 4. 伪静态（可选）

不配也能用，只是 URL 会带 `index.php?s=`。配置后地址更干净：

```nginx
location / {
    try_files $uri $uri/ /index.php?s=$uri&$args;
}
```

Apache 用仓库自带的 `public/.htaccess`（需开启 `mod_rewrite`）。

配好可访问 `域名/check-rewrite.php` 一键自检，看完删掉即可。

### 5. 运行安装向导

访问 `域名/install.php`，填写数据库、站点名、管理员账号。

- 安装前会先检查环境与目录权限，**任一项不通过就不会建表**
- 建表过程中出错会**自动回滚**本次创建的表，修好可直接重装
- 安装完默认 `链接方式 = 自动`

**装完请删除 `public/install.php` 与 `install/` 目录。**

### 6. 进后台

| 情况 | 地址 |
|---|---|
| 没配伪静态 | `域名/index.php?s=/admin/login` |
| 配好伪静态 | `域名/admin/login` |

这个地址安装完成页会直接告诉你，两个都能进。

---

## Docker（可选，自建）

仓库自带 `Dockerfile`（PHP 8.2 + Apache + gd/zip/opcache 运行环境）与 `docker-compose.yml`（app + mysql）。

```sh
docker compose build && docker compose up -d
```

镜像只提供运行环境，博客代码通过卷挂载进容器。不想用容器可以不看这一节。

---

## 目录结构

```
├── app/                应用（控制器 / 模型 / 中间件 / 服务）
├── config/             配置（数据库、会话、路由、版本号）
├── dist/               发布的安装包
├── docker/             Docker 运行环境配置
├── install/            安装向导数据（装完可删）
├── public/             Web 根目录
│   ├── static/         CSS / JS / 图标
│   └── storage/        用户上传（uploads、tools）
├── route/              路由
├── view/               模板
├── vendor/             依赖（已内置）
├── docs/               安装教程、功能说明
└── think               命令行入口
```

---

## 常见问题

| 现象 | 原因 / 处理 |
|---|---|
| `/admin` 404 | 站点根目录没指向 `public/`，或伪静态没生效。先用 `域名/index.php?s=/admin/login` 进后台 |
| 前台提示「操作失败，请稍后重试」 | 链接方式与实际部署不匹配。后台 → 站点设置 → 链接方式，选「自动」或「兼容模式」 |
| 安装时提示目录不可写 | 按提示执行一次 `chmod -R 775 runtime public/storage && chown -R www-data:www-data runtime public/storage`（宝塔一般是 `www:www`，Docker 是 `33:33`） |
| 安装失败后无法重装 | 新版本会自动回滚，若仍有残留：删掉库中同前缀的表再装 |
| 重定向次数过多 | 伪静态规则没排除 `index.php`，改用上面的 `try_files` 写法 |

---

## 版本与更新

- 版本号唯一来源：`config/version.php`
- 仓库根目录的 **`version.json`** 与版本号同步，作为对外公布的最新版本：

```json
{
  "name": "finally-blog",
  "version": "1.0.0",
  "released_at": "2026-12-01",
  "repo": "https://github.com/pjaxcn/finally-blog",
  "release_url": "https://github.com/pjaxcn/finally-blog/releases/latest",
  "changelog": ["首个版本：文章与笔记混排、Pjax、Markdown + 目录"]
}
```

- 后台「站点设置 → 系统 → 程序更新」点「检查更新」即可：仓库地址写死在 `config/version.php` 的 `repo` 字段，**无需任何配置**（公开仓库直接读取 `version.json`）
- 升级**按小版本逐个进行**，不会跨大版本跳转；更新完成后重新点一次「检查更新」，显示「已是最新版本」即表示更新成功

### 一键升级（后台）

后台「程序更新」检查到新版本时，会出现 **「立即升级到 vX.Y.Z」** 按钮，点一下自动完成：

```
下载安装包 → 校验 SHA256 → 备份数据库 → 备份代码 → 解压覆盖
→ 执行 migrations/*.sql → 更新版本号 → 清缓存
```

- 失败自动回滚（代码从备份还原、数据库从 dump 还原）
- 备份位置：`runtime/backup/upgrade-时间戳/`（`code.zip` + `database.sql`）
- 覆盖时**永不改动**：`.env`、`install.lock`、`runtime/`、`public/storage/uploads|tools/`、`public/robots.txt`
- 包里没有的旧文件**不会删除**

**前提**：PHP 运行用户对站点目录有写权限，否则第一步预检就会拦下来并提示。

### 数据库增量脚本

升级时按版本号顺序执行 `migrations/*.sql`，执行记录写入 `pjax_migrations` 表（版本、文件名、md5、时间）。

```sql
-- migrations/1.8.1.sql
ALTER TABLE `pjax_settings`
  ADD COLUMN `remark` varchar(200) NOT NULL DEFAULT '' COMMENT '备注';
```

约定：

| 规则 | 说明 |
|---|---|
| 文件名 = 目标版本号 | 如 `1.8.1.sql`，按 `version_compare` 排序执行 |
| 只跑比当前版本新的 | 已记录在 `pjax_migrations` 的会跳过 |
| 尽量幂等 | 重复执行报「Duplicate column / already exists」会被忽略 |
| DDL 不能回滚 | 所以升级前一定会先整库备份，失败时用备份还原 |

### 发版流程

1. 修改 `config/version.php` 里的 `version`（如 `1.0.0` → `1.0.1`）
2. 重新打包 `dist/finally-blog-install-<version>.tar.gz`
3. 提交并推送代码
4. 执行发布脚本：

```powershell
powershell -ExecutionPolicy Bypass -File tools\release.ps1
```

脚本会自动：打标签 `v<version>` → 推送标签 → 创建 GitHub Release → 上传安装包。

> Token 读取顺序：环境变量 `GITHUB_TOKEN` → `%USERPROFILE%\.config\github\finally-blog.token`。
> Token 只在本机保存，**不会**提交到仓库。

### 更新记录

| 版本 | 日期 | 内容 |
|---|---|---|
| 1.0.0 | 2026-11-30 | 首个版本：文章与笔记、Pjax、Markdown + 目录、话题与 emoji、三种登录、后台全模块、兼容模式、程序更新检查 |
| 1.0.1 | 2026-12-01 | 新增 `version.json`；后台「程序更新」支持填仓库地址直接比对版本；发布脚本自动同步 version.json |
| 1.0.2 | 2026-12-01 | 仓库地址写死（后台无需配置）、去掉 Token；改用 GitHub API 读取 version.json |
| 1.8.0 | 2026-12-01 | 版本号 1.8.0，用于验证更新流程（功能同 1.0.2） |
| 1.8.2 | 2026-12-01 | 升级确认改用站内弹窗（禁用原生 alert/confirm）；修复升级器写版本号误判 |
| 1.8.3 | 2026-12-01 | 备份永久保留（移除保留天数设置，不再自动清理） |
| 1.8.4 | 2026-12-01 | 修复升级器解压出空文件（改用系统 tar + 纯 PHP 兜底，并加内容校验） |
| 1.8.5 | 2026-12-01 | 「程序更新」提示文案调整（仓库地址为 github，更新失败请检查网络） |

---

## 许可

个人项目，供学习与自用。第三方依赖版权归各自作者所有（ThinkPHP 采用 Apache-2.0）。
