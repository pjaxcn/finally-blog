# Finally Blog

**版本 1.8.5** · PHP 8.1+ · ThinkPHP 8 · 无需 Composer

## 项目介绍

Finally Blog 是一个轻量的个人博客系统，**文章与笔记混排**，前后台一体，解压即用。

- 基于 ThinkPHP 8，`vendor/` 已内置，**不需要 Composer**
- 文章支持封面、分类、话题、Markdown 正文与自动目录
- 笔记是短内容，首页直接发布，支持 `#话题` 与 emoji 混排
- 前台 Pjax 无刷新翻页，浅色 / 深色 / 跟随系统主题
- 后台包含内容、媒体、评论、用户、页面、站点设置、备份等模块
- 链接方式三档：**自动**（有伪静态用漂亮地址，没有自动退回动态地址）、伪静态、兼容模式
- 后台内置「程序更新」：从 GitHub 读取版本号，可一键升级并自动备份、失败回滚

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | **8.1+**，扩展：`pdo_mysql`、`mbstring`、`curl`、`fileinfo`、`gd`、`zip` |
| 数据库 | MySQL **5.7+** / MariaDB 10.3+ |
| Web 服务器 | Nginx 或 Apache，**站点根目录指向 `public/`** |
| 磁盘 | 建议预留 300MB 以上（升级时需要备份空间） |
| 其它 | 不需要 Composer；升级功能需要 `exec` 可用（不可用时自动改用纯 PHP 解压） |

## 安装教程

### 1. 下载安装包

👉 https://github.com/pjaxcn/finally-blog/releases/latest

下载 `finally-blog-install-<版本>.tar.gz`（约 805 KB）。

### 2. 解压到站点目录

```sh
mkdir -p /www/wwwroot/blog
tar -xzf finally-blog-install-1.8.5.tar.gz -C /www/wwwroot/blog
```

解压后目录直接是 `app/ config/ public/ ...`，**没有外层目录**。
包内 `runtime/` 与 `public/storage/` 权限为 777，安装器会补齐子目录并调成 775。

### 3. 站点根目录指向 public/

| 环境 | 配置 |
|---|---|
| Nginx | `root /www/wwwroot/blog/public;` |
| Apache | `DocumentRoot "/www/wwwroot/blog/public"`，并开启 `AllowOverride All` |
| 宝塔面板 | 站点目录选择 `.../blog/public` |

> 指错目录是最常见的坑：如果 `/admin` 或 `/index.php` 都 404，先检查这里。

### 4. 伪静态（可选）

不配置也能用，只是地址会带 `index.php?s=`。配置后地址更简洁：

```nginx
location / {
    try_files $uri $uri/ /index.php?s=$uri&$args;
}
```

Apache 使用自带的 `public/.htaccess`（需启用 `mod_rewrite`）。
配置完可访问 `域名/check-rewrite.php` 一键自检，看完删除即可。

### 5. 运行安装向导

访问 `域名/install.php`，填写数据库、站点名称、管理员账号。

- 安装前会先检查环境与目录权限，任一项不通过**不会创建任何数据表**
- 建表过程中出错会**自动回滚**本次创建的表，修好可直接重装
- 管理员账号与用户名无关，始终绑定超级管理员角色

**装完请删除 `public/install.php` 与 `install/` 目录。**

### 6. 进入后台

| 情况 | 地址 |
|---|---|
| 未配置伪静态 | `域名/index.php?s=/admin/login` |
| 已配置伪静态 | `域名/admin/login` |

安装完成页会直接给出可用地址，两种写法都能进。

## 常见问题

**Q：访问 `/admin` 404？**
站点根目录没指向 `public/`，或伪静态没生效。先用 `域名/index.php?s=/admin/login` 进后台，再检查服务器配置。

**Q：前台提示「操作失败，请稍后重试」？**
链接方式与实际部署不匹配。后台 → 站点设置 → 链接方式，选择「自动」或「兼容模式」即可。

**Q：安装时提示目录不可写？**
按提示执行一次：

```sh
chmod -R 775 runtime public/storage
chown -R www-data:www-data runtime public/storage   # 宝塔一般是 www:www，Docker 是 33:33
```

**Q：安装失败后无法重装？**
新版安装器会自动回滚；若仍有残留，手动删除数据库中同前缀的数据表后重新安装。

**Q：提示「重定向次数过多」？**
伪静态规则没排除 `index.php`，改用上面的 `try_files` 写法。

**Q：后台点「更新」提示失败？**
更新包在 GitHub，**更新不成功请先检查服务器网络能否访问 github.com**（部分机器需要代理或 DNS 修正）。

**Q：备份会占用很多空间吗？**
不会自动删除，备份永久保留在 `runtime/backup/`，需要时手动清理。

## 许可

个人项目，供学习与自用。第三方依赖版权归各自作者所有（ThinkPHP 采用 Apache-2.0）。
