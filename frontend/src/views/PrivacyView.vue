<template>
  <div>
    <h1 class="section-title">内容与隐私说明</h1>
    <p class="section-subtitle">我们收集什么、怎么用、哪些内容会离开本站</p>

    <div class="pv-container">
      <div class="pv-note">
        <strong>诚实声明</strong>：本页只描述本站<strong>实际</strong>如何运作，不做超出实现的法律承诺。
        涉及第三方 AI 服务商的数据用途与保留期，<strong>以各服务商条款为准</strong>，本站不作承诺。
        最后更新：{{ UPDATED }}。
      </div>

      <section class="pv-section">
        <h2>一、我们收集哪些信息</h2>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>类别</th><th>具体内容</th><th>用途</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>账号</td>
                <td>邮箱、昵称、头像、简介；密码以 <span class="mono">bcrypt</span> 单向哈希存储，<strong>本站不保存明文密码</strong></td>
                <td>登录、找回、通知与展示</td>
              </tr>
              <tr>
                <td>投稿</td>
                <td>标题、说明文字、图片、附件（源文件 / 工程包）、分类与标签</td>
                <td>审核与上架展示</td>
              </tr>
              <tr>
                <td>互动</td>
                <td>评论、点赞与收藏、站内通知</td>
                <td>社区功能展示</td>
              </tr>
              <tr>
                <td>访问记录</td>
                <td>IP、浏览器标识、访问路径与时间</td>
                <td>站点统计、故障排查、防滥用</td>
              </tr>
              <tr>
                <td>AI 用量</td>
                <td>只记长度、耗时、成功与否、场景名等<strong>度量指标</strong></td>
                <td>成本与可用性监控；<strong>不记录对话正文</strong></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="pv-section">
        <h2>二、AI 会处理什么，内容会去哪里</h2>
        <p class="pv-lead">
          本站使用了 AI 能力（安全审核、文案助手、智能客服）。下面逐条说明各类内容
          <strong>在哪处理</strong>、<strong>会不会离开本站</strong>。
        </p>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>内容</th><th>怎么处理</th><th>是否离开本站</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>投稿文字</td>
                <td>站内敏感词比对 + AI 语义审核</td>
                <td class="pv-out">会：文字会发送给 AI 服务商</td>
              </tr>
              <tr>
                <td>投稿图片（默认）</td>
                <td>服务器本地完成：指纹比对、内嵌文本检查、本机文字识别（OCR）</td>
                <td class="pv-in">不会：全程在本站服务器本地</td>
              </tr>
              <tr>
                <td>投稿图片（管理员识图）</td>
                <td>管理员在审核详情点击「生成简介 / 标签」时，图片才随请求上传</td>
                <td class="pv-out">
                  会：图片会上传至<strong>第三方 AI 服务商</strong>处理（每次最多 3 张、单张不超过 4MB）；
                  <strong>该动作由人工点击触发，不会自动发生</strong>
                </td>
              </tr>
              <tr>
                <td>智能客服提问</td>
                <td>文字进入站内知识库检索 + AI 生成回答</td>
                <td class="pv-out">会：文字会发送给 AI 服务商（仅文字）</td>
              </tr>
              <tr>
                <td>客服里拖入的图片</td>
                <td><strong>只在你的浏览器本地</strong>分析尺寸、比例、清晰度，作为线索并入提问文字</td>
                <td class="pv-in">不会：图片不上传、不发送给视觉模型</td>
              </tr>
              <tr>
                <td>语音提问</td>
                <td>使用浏览器原生语音识别（Web Speech API）转成文字</td>
                <td class="pv-out">音频由<strong>浏览器厂商的语音服务</strong>处理，本站不接收音频文件</td>
              </tr>
              <tr>
                <td>语音播报</td>
                <td>浏览器本地语音合成</td>
                <td class="pv-in">不会</td>
              </tr>
              <tr>
                <td>浏览、检索、游戏</td>
                <td>站内完成</td>
                <td class="pv-in">不会</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="pv-lead pv-lead--quiet">
          补充：AI 生成的简介、标签、文案等建议，<strong>不会自动写入</strong>你的内容，
          必须由管理员点击「采纳」才会生效，并留有 AI 参与标记。
        </p>
      </section>

      <section class="pv-section">
        <h2>三、我们不做的事</h2>
        <ul class="pv-list">
          <li>不把 AI 对话正文落库（<span class="mono">ai_usage</span> 只存度量指标，存不下你说了什么）。</li>
          <li>不把用户数据卖给或提供给第三方做营销推广。</li>
          <li>不让 AI 结论直接决定账号处置：AI 只给判定与线索，最终处置由人工复核。</li>
          <li>AI 生成的内容都有显式标识，可被识别与追溯。</li>
        </ul>
      </section>

      <section class="pv-section">
        <h2>四、Cookie 与浏览器本地存储</h2>
        <ul class="pv-list">
          <li><strong>localStorage</strong>：登录凭证、访客标识、主题偏好、小游戏记录、客服窗口位置、每日一筒抽签记录。</li>
          <li><strong>sessionStorage</strong>：本次会话的 AI 会话号（随机不透明标识，不含你的身份，也不含对话正文）。</li>
          <li>清空浏览器存储会退出登录并丢失本地个性化设置，但不影响正常浏览。</li>
        </ul>
      </section>

      <section class="pv-section">
        <h2>五、你的选择</h2>
        <ul class="pv-list">
          <li>投稿时可以只提交文字，不上传图片或附件。</li>
          <li>个人中心可自行修改昵称、头像、简介等资料。</li>
          <li>
            如果你<strong>不接受投稿图片被第三方 AI 服务商处理</strong>，请在投稿时通过
            <RouterLink to="/contact">联系我们</RouterLink> 的渠道告知，我们会以只做本地检查的方式审核你的投稿。
          </li>
          <li>
            需要更正或删除已提交的投稿、或注销账号，同样可通过
            <RouterLink to="/contact">联系我们</RouterLink> 提出，我们会按站内流程处理。
          </li>
        </ul>
      </section>

      <section class="pv-section">
        <h2>六、说明的变更</h2>
        <p class="pv-lead">
          本说明如有实质性变更（例如新接入一家 AI 服务商、或新增一类内容外发场景），
          我们会同步更新本页日期，并在「更新日志」中记录。
        </p>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
// 只描述实际做法；变更时同步改这里与「更新日志」
const UPDATED = '2026-10-15'
</script>

<style scoped>
.pv-container {
  max-width: 900px;
  margin: 0 auto;
  padding: 0 1rem 3rem;
}

.pv-note {
  background: var(--surface);
  border: 1px solid var(--line);
  border-left: 3px solid var(--accent);
  border-radius: var(--radius);
  padding: 0.9rem 1.1rem;
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.75;
  margin-bottom: 2rem;
}

.pv-note strong {
  color: var(--text);
}

.pv-section {
  margin-bottom: 2.2rem;
}

.pv-section h2 {
  font-size: 1.05rem;
  color: var(--text);
  margin-bottom: 0.75rem;
  padding-bottom: 0.4rem;
  border-bottom: 1px solid var(--line);
}

.pv-lead {
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.8;
  margin-bottom: 0.9rem;
}

.pv-lead--quiet {
  margin-top: 0.9rem;
  margin-bottom: 0;
  opacity: 0.85;
}

.pv-table-wrap {
  overflow-x: auto;
}

.pv-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.88rem;
  line-height: 1.7;
}

.pv-table th,
.pv-table td {
  border: 1px solid var(--line);
  padding: 0.6rem 0.75rem;
  text-align: left;
  vertical-align: top;
  color: var(--text-dim);
}

.pv-table th {
  background: var(--surface-hover);
  color: var(--text);
  font-weight: 600;
  white-space: nowrap;
}

.pv-table td:first-child {
  color: var(--text);
  white-space: nowrap;
}

.pv-in {
  color: var(--text) !important;
}

.pv-out {
  color: var(--accent) !important;
}

.pv-list {
  margin: 0;
  padding-left: 1.2rem;
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.9;
}

.pv-list :deep(a),
.pv-list a {
  color: var(--accent);
  text-decoration: none;
}

.pv-list a:hover {
  text-decoration: underline;
}

.mono {
  font-family: var(--font-mono);
  font-size: 0.86em;
  color: var(--text);
}

@media (max-width: 768px) {
  .pv-table {
    font-size: 0.82rem;
  }

  .pv-table td:first-child {
    white-space: normal;
  }
}
</style>
