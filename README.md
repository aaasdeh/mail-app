<p align="center">
  <img src="public/assets/mail-app-logo.svg" width="96" alt="Mail App Logo">
</p>

# Mail App

![Version](https://img.shields.io/badge/version-1.0.0-blue)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![SQLite](https://img.shields.io/badge/database-SQLite-0f766e)
![Docker](https://img.shields.io/badge/deploy-Docker%20%2F%201Panel-2563eb)
![License](https://img.shields.io/badge/license-MIT-green)

Mail App 是一个轻量级、可自托管的 Outlook / Microsoft 365 邮箱管理后台。它通过 Microsoft Graph API 读取邮件，支持集中管理多个已授权邮箱账号，并提供管理员、普通用户、邮箱分配、设备码登录、加密备份等功能。

> 当前版本：`v1.0.0`  
> 发布日期：`2026-07-05`

## 项目定位

Mail App 用来管理已经获得授权的 Outlook / Microsoft 365 邮箱账号，请只在你拥有合法访问权限的邮箱账号上使用本项目。

## 功能特性

- 管理员初始化安装与登录
- 邮箱账号增删改查
- 批量导入邮箱账号
- 支持 `邮箱----密码`、`邮箱----密码----client_id----refresh_token` 等导入格式
- 设备码登录 Microsoft 应用，并自动保存 `refresh_token`
- 使用 Microsoft Graph 查看邮件、搜索邮件、查看邮件正文
- 下载普通文件附件
- 普通用户管理
- 管理员可给普通用户分配邮箱账号
- 普通用户只能查看被分配的邮箱，不能添加、导入、更新或删除邮箱账号
- 邮箱密码、client secret、refresh token 落库加密保存
- 页面中敏感字段用圆点显示，不直接暴露
- `.mailvault` 加密导出与导入
- `.mailvault` 使用导出时设置的包密码加密，可跨服务器恢复
- 响应式后台界面
- 主题切换
- Docker / Docker Compose 部署
- 1Panel + OpenResty 反向代理部署

## 技术栈

- PHP 8.1+
- SQLite
- Apache rewrite
- Microsoft Graph API
- Docker / Docker Compose
- 1Panel / OpenResty

## 目录结构

```text
mail_app/
├── public/              # Web 入口与静态资源
├── src/                 # 应用核心代码
├── templates/           # PHP 页面模板
├── data/                # SQLite 数据库目录，运行后生成数据
├── tmp/                 # 临时目录
├── Dockerfile
├── docker-compose.yml
├── .env.example
├── CHANGELOG.md
├── LICENSE
└── README.md
```

## 快速开始

复制环境变量文件：

```bash
cp .env.example .env
```

修改 `.env`：

```env
APP_NAME=Mail App
APP_ENV=production
APP_DEBUG=false
APP_URL=https://mail.example.com
APP_KEY=change-me-to-a-64-character-random-secret
DB_PATH=data/mail_app.sqlite
HTTP_PROXY=
CURL_CA_BUNDLE=
CURL_SSL_VERIFY=true
```

生成一个随机 `APP_KEY`：

```bash
openssl rand -hex 32
```

`APP_KEY` 用于加密数据库中的邮箱密码、client secret 和 refresh token。项目上线并产生数据后，不要随意更换 `APP_KEY`，否则旧数据将无法解密。

启动：

```bash
docker compose up -d --build
```

默认容器端口只绑定在服务器本机：

```text
http://127.0.0.1:18080
```

生产环境建议通过域名和 HTTPS 访问，不建议直接对公网开放容器端口。

首次访问：

```text
https://你的域名/setup
```

创建管理员账号后，通过下面地址登录：

```text
https://你的域名/login
```

## 1Panel 部署

推荐使用 1Panel 的 Docker Compose 编排部署。

### 1. 上传项目

在服务器创建目录：

```text
/opt/mail_app
```

上传项目文件到该目录。

如果使用发布包，Linux 服务器建议使用 `.tar.gz` 包并通过 `tar` 解压，避免 Windows zip 在部分环境中把路径分隔符解压成异常文件名。

示例：

```bash
mkdir -p /opt/mail_app
tar -xzf mail_app_v1.0.0_linux.tar.gz -C /opt/mail_app
```

### 2. 创建环境变量

```bash
cd /opt/mail_app
cp .env.example .env
```

编辑 `.env`：

```env
APP_URL=https://mail.example.com
APP_KEY=替换为 openssl rand -hex 32 生成的值
```

### 3. 确认目录权限

SQLite 需要对 `data/` 和 `tmp/` 有写入权限：

```bash
mkdir -p data tmp
chown -R 33:33 data tmp
chmod -R 775 data tmp
```

`33:33` 是容器内 Apache `www-data` 用户的常见 UID/GID。

### 4. 创建编排

进入 1Panel：

```text
容器 -> 编排 -> 创建编排
```

选择：

```text
/opt/mail_app/docker-compose.yml
```

启动编排。

默认 `docker-compose.yml`：

```yaml
services:
  mail-app:
    build: .
    container_name: mail_app
    restart: unless-stopped
    ports:
      - "127.0.0.1:18080:80"
    env_file:
      - .env
    volumes:
      - ./data:/var/www/html/data
      - ./tmp:/var/www/html/tmp
```

### 5. 创建反向代理网站

在 1Panel 网站中创建反向代理：

```text
主域名：mail.example.com
代理地址：http://127.0.0.1:18080
```

然后申请 SSL 证书并开启 HTTPS。

### 6. 验证

在服务器上测试容器端口：

```bash
curl -i http://127.0.0.1:18080/
```

正常情况下会返回登录页或跳转到 `/login`，不应该出现 Apache 默认 404。

## 不使用 Docker

服务器需要安装：

- PHP 8.1+
- pdo_sqlite
- openssl
- curl
- json
- Apache rewrite 或等价伪静态配置

网站根目录需要指向：

```text
public/
```

并确保 PHP 进程对以下目录有写入权限：

```text
data/
tmp/
```

## Microsoft Graph 授权

建议授权范围：

```text
offline_access Mail.Read
```

个人 Outlook / Hotmail 账号通常使用：

```text
tenant=consumers
```

工作或学校账号可使用：

```text
tenant=organizations
```

或具体 tenant id。

后台支持设备码登录，不依赖 Redirect URI。导入只有邮箱和密码的账号后，可以填写应用 `client_id`，再通过“登录应用”完成授权并自动保存 `refresh_token`。

## 批量导入格式

每行一个账号：

```text
email@example.com----password
email@example.com----password----client-id----refresh-token
email@example.com----client-id----refresh-token
```

说明：

- 只有邮箱和密码时，会使用导入页填写的默认 `client_id`
- 缺少 `refresh_token` 的账号会标记为待登录应用
- 重复邮箱会更新原记录
- 导入已有 `refresh_token` 时，可以选择导入时验证 token

## 加密包导入导出

管理员可以在邮箱账号页导出 `.mailvault` 加密包。

特点：

- 导出时填写一个包密码
- 导入时填写同一个包密码
- `.mailvault` 不依赖服务器的 `APP_KEY`
- 可以跨服务器恢复邮箱账号信息
- 文件内包含可恢复的邮箱、密码、client id、client secret、refresh token 等信息

请妥善保存 `.mailvault` 文件和包密码。

## 备份与迁移

完整迁移一个已运行实例时，至少备份：

```text
.env
data/mail_app.sqlite
```

`.env` 中的 `APP_KEY` 必须与数据库匹配，否则数据库里的加密字段无法解密。

只迁移邮箱账号信息时，也可以使用后台导出的 `.mailvault` 文件，在新服务器输入同一个包密码导入。

## 安全建议

- 使用 HTTPS
- 不要公开提交 `.env`
- 不要公开提交 `data/` 中的 SQLite 数据库
- 不要把 `18080` 这类容器端口直接暴露到公网
- 建议通过 1Panel / OpenResty / Nginx 反向代理访问
- 管理员密码使用高强度密码
- 普通用户只分配必要邮箱
- 定期备份 `.env` 和 SQLite 数据库
- `.mailvault` 导出包应视为敏感文件保存

## 常见问题

### 打开网站显示 Apache 404

检查项目是否正确解压出目录结构：

```text
public/index.php
src/Application.php
templates/layout.php
```

如果看到类似 `public\index.php` 这样的文件名，说明解压方式不适合 Linux，请改用 `.tar.gz` 发布包重新解压。

### 报错 unable to open database file

通常是 `data/` 权限不足。

```bash
cd /opt/mail_app
mkdir -p data tmp
chown -R 33:33 data tmp
chmod -R 775 data tmp
docker compose restart
```

### 更换服务器后 token 解密失败

检查新服务器 `.env` 中的 `APP_KEY` 是否和旧服务器一致。

### `.mailvault` 能不能跨服务器导入

可以。`.mailvault` 使用导出时填写的包密码加密，不要求新旧服务器 `APP_KEY` 一致。

### 设备码登录需要配置 Redirect URI 吗

不需要。设备码登录不会使用回调地址。

### 云服务器请求 Microsoft 接口失败

检查服务器网络是否能访问 Microsoft 登录和 Graph API。如果需要代理，可以设置：

```env
HTTP_PROXY=http://proxy-host:proxy-port
```

## 致谢

本项目的部分前端视觉风格参考了 [router-for-me/Cli-Proxy-API-Management-Center](https://github.com/router-for-me/Cli-Proxy-API-Management-Center)，感谢 Router-For.ME 项目的开源工作。

## 开源协议

本项目基于 [MIT License](LICENSE) 开源。
