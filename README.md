# TypechoUpyunToken

Typecho 1.3.0 插件：为又拍云 CDN 图片资源自动追加 Token 防盗链参数。

项目仓库：https://github.com/sky1wu/TypechoUpyunToken

插件会在前台最终 HTML 输出阶段扫描图片 URL，只处理配置在白名单里的 CDN 域名，并按又拍云 Token 防盗链算法生成 `_upt` 参数：

```text
sign = MD5(secret & etime & URI)
_upt = sign 的中间 8 位 + etime
```

其中 `URI` 是 URL 路径部分，不包含 query string。

## 安装

将本目录放到 Typecho 的插件目录：

```text
usr/plugins/TypechoUpyunToken/
```

然后在 Typecho 后台启用 `TypechoUpyunToken`。

## 配置

- 又拍云 CDN 域名白名单：支持一行一个或逗号分隔，例如 `images.example.com`。
- Token 密钥：必须与又拍云 CDN 控制台 Token 防盗链配置的密钥一致。
- Token 有效期：单位秒，默认 `600`。

又拍云控制台也需要启用 Token 防盗链，并填写同一个密钥。

## 行为

- 支持 `https://images.example.com/a.jpg`、`http://images.example.com/a.jpg`、`//images.example.com/a.jpg`、`images.example.com/a.jpg`。
- 输出统一使用 `https://`。
- 支持常见图片扩展：`jpg`、`jpeg`、`png`、`gif`、`webp`、`avif`、`svg`、`bmp`、`ico`。
- 已存在的 query 参数会保留。
- 已存在的 `_upt` 会被替换，避免重复签名。
- 非白名单域名和非图片 URL 不会改变。

## 测试

```bash
php -l Plugin.php
php tests/transform.php
```

## 协议

MIT License

## 参考

- 又拍云 Token 防盗链文档：https://help.upyun.com/knowledge-base/cdn-token-limite/
- Typecho Hook 文档：https://docs.typecho.org/plugins/hooks
- Typecho 插件结构文档：https://docs.typecho.org/plugins/hello-world
