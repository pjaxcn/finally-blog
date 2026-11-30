# Finally Blog

一个轻量的个人博客系统：**文章 + 笔记混排**，前后台一体，基于 ThinkPHP 8 + PHP 8.1，**不需要 Composer**（依赖已内置）。

---

## 功能特性

### 前台

| 功能 | 说明 |
|---|---|
| 文章 + 笔记 | 文章带标题、封面、分类、话题、独立详情页；笔记是短内容，首页直接发布 |
| Pjax 翻页 | 无刷新切换页面，滚动位置与导航高亮自动同步 |
| Markdown | 标题、代码块、引用、列表、表格、图片，二级标题自动生成目录锚点 |
| 话题 | `#话题` 就地渲染成行内标签，支持 emoji（如 `#😀话题`），emoji 与文字可混排 |
| 表情面板 | 写笔记时内置 140 个常用 emoji，点选即插入光标处 |
| 登录方式 | 账号密码 / QQ / 微信 / GitHub，第三方登录需先在个人中心绑定 |
| 主题 | 浅色 / 深色 / 跟随系统，悬浮按钮一键切换 |
| 其它 | 点赞、收藏、评论、订阅（RSS `/feed`）、站点地图 `/sitemap.xml`、全文搜索 |

### 后台

| 模块 | 说明 |
|---|---|
| 内容 | 文章 / 笔记增删改查、草稿、置顶、分类、话题、自动保存 |
| 媒体 | 图片上传、粘贴上传、拖拽排序、复制地址 |
| 评论 | 审核、回复、敏感词、频率限制 |
| 用户 | 角色权限（超级管理员 / 副站长 / 作者 / 注册用户）、第三方绑定解绑 |
| 页面 | 独立页面管理、导航开关、拖拽排序 |
| 站点设置 | 基本信息、外观、内容显示、评论、第三方登录、邮件与企业微信通知、SEO、存储与备份、程序更新 |
| 系统 | 数据库备份/恢复、运行日志、上传体积限制 |

### 链接方式

三种模式，后台「站点设置 → 链接方式」切换：

| 模式 | 地址形态 | 说明 |
|---|---|---|
| **自动（推荐）** | 自动判断 | 伪静态可用就用 `/archives`，不可用自动退回 `/index.php?s=/archives` |
| 伪静态 | `/archives`、`/1.html` | 需要 Nginx / Apache 伪静态规则 |
| 兼容模式 | `/index.php?s=/archives` | 完全不需要伪静态，装好即可用 |

---

## 环境要求

- PHP **8.1+**，扩展：`pdo_mysql`、`mbstring`、`curl`、`fileinfo`、`gd`（图片处理）
- MySQL **5.7+** / MariaDB 10.3+
- Web 服务器：Nginx 或 Apache（根目录指向 `public/`）
- 可选：Composer（仅在你需要更新依赖时用，正常部署不需要）

---

## 快速开始

1. 上传代码到站点目录，**网站根目录指向 `public/`**
2. 配置伪静态（可选，不配置就用兼容模式）
   - Nginx：
     ```nginx
     location / {
         try_files $uri $uri/ /index.php?s=$uri&$args;
     }
     ```
   - Apache：启用 `mod_rewrite`，`public/.htaccess` 已内置规则
3. 访问 `域名/install.php` 走安装向导（填数据库、站点名、管理员账号）
4. 装完删除 `public/install.php` 与 `install/` 目录
5. 后台地址：`域名/index.php?s=/admin/login`（配好伪静态后 `域名/admin/login` 也可）

> 忘记伪静态是否配置正确？访问 `域名/check-rewrite.php` 有一键自检（检测完可删除该文件）。

### Docker 部署

```yaml
services:
  blog:
    image: your-registry/finally-blog:latest
    environment:
      - TZ=Asia/Shanghai
    volumes:
      - ./blog:/var/www/html
  db:
    image: mysql:8.0
    environment:
      MYSQL_ROOT_PASSWORD: 改成你的密码
      MYSQL_DATABASE: blog
```

> 数据库地址填 `db`（容器名），不是 `127.0.0.1`。

---

## 目录结构

```
├── app/                应用代码（控制器 / 模型 / 中间件 / 服务）
│   ├── controller/     前台与后台控制器
│   ├── model/          数据模型
│   ├── middleware/     全局中间件（会话、访问统计、链接模式、路径清洗）
│   └── service/        Markdown、备份、上传等
├── config/             配置（数据库、会话、路由、版本号）
├── install/            安装向导用的 SQL 与模板
├── public/             Web 根目录
│   ├── static/         CSS / JS / 图标
│   └── storage/        用户上传（uploads、tools）
├── route/              路由定义
├── view/               模板
├── vendor/             依赖（已内置，无需 Composer）
├── docs/               安装教程、功能说明
└── think               CLI 入口
```

---

## 版本与更新

- 版本号唯一来源：`config/version.php`
- 后台「站点设置 → 系统 → 程序更新」可检查远程版本清单
- 升级按**小版本逐个**进行（清单里 `from` 字段决定链路），不会跨大版本跳转
- 清单格式与服务端方案见源码内 `app/controller/admin/Update.php` 注释

---

## 许可

个人项目，供学习与自用。第三方依赖版权归各自作者所有（ThinkPHP 采用 Apache-2.0）。
