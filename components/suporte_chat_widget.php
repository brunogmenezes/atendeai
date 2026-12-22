<?php
/**
 * components/suporte_chat_widget.php
 * Widget flutuante de Chat de Suporte conectado ao Portal Manager via endpoint_suporte_manager.php.
 */
$pmSuporteNaoLidasInicial = (int)($statusAssinatura['suporte_nao_lidas'] ?? 0);
?>
<style>
  #pm-chat-fab {
    position: fixed; right: 20px; bottom: 20px; z-index: 1040;
    width: 54px; height: 54px; border-radius: 9999px; border: none;
    background: linear-gradient(135deg, #0f172a 0%, #2563eb 100%);
    color: #fff; cursor: pointer;
    box-shadow: 0 10px 26px rgba(37, 99, 235, 0.35);
    display: flex; align-items: center; justify-content: center;
    font-size: 20px; transition: transform .15s ease, box-shadow .15s ease;
  }
  #pm-chat-fab:hover {
    transform: translateY(-2px) scale(1.04);
    box-shadow: 0 14px 30px rgba(37, 99, 235, 0.45);
  }
  #pm-chat-badge {
    position: absolute; top: -4px; right: -4px;
    min-width: 20px; height: 20px; padding: 0 6px; border-radius: 9999px;
    background: #ef4444; color: #fff; font-size: 11px; font-weight: 700;
    display: none; align-items: center; justify-content: center;
    border: 2px solid #fff;
  }
  #pm-chat-box {
    position: fixed; right: 20px; bottom: 84px; z-index: 1045;
    width: 375px; max-width: calc(100vw - 24px); height: 520px; max-height: calc(100vh - 110px);
    background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.24);
    display: none; flex-direction: column; overflow: hidden;
    font-family: "Public Sans", system-ui, -apple-system, sans-serif;
  }
  .pm-chat-header {
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
    color: #fff; padding: 14px 16px;
    display: flex; align-items: center; justify-content: space-between;
  }
  .pm-chat-header h4 { margin: 0; font-size: 14px; font-weight: 700; color: #fff; }
  .pm-chat-header small { font-size: 11px; color: #bfdbfe; display: block; }
  .pm-chat-btn-icon {
    background: transparent; border: none; color: #cbd5e1; cursor: pointer;
    font-size: 15px; padding: 5px 8px; border-radius: 8px;
  }
  .pm-chat-btn-icon:hover { background: rgba(255,255,255,.14); color: #fff; }
  .pm-chat-body { flex: 1; overflow-y: auto; padding: 12px; background: #f8fafc; }
  .pm-chat-conv-item {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
    padding: 10px 12px; margin-bottom: 8px; cursor: pointer; text-align: left; width: 100%;
    transition: border-color .15s ease, box-shadow .15s ease;
  }
  .pm-chat-conv-item:hover { border-color: #2563eb; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.08); }
  .pm-msg-row { display: flex; margin-bottom: 10px; }
  .pm-msg-row.me { justify-content: flex-end; }
  .pm-msg-row.sys { justify-content: center; }
  .pm-msg-bubble {
    max-width: 82%; padding: 8px 12px; border-radius: 14px; font-size: 13px; line-height: 1.45;
    word-break: break-word; white-space: pre-wrap;
  }
  .pm-msg-row.me .pm-msg-bubble { background: #2563eb; color: #fff; border-bottom-right-radius: 4px; }
  .pm-msg-row.other .pm-msg-bubble { background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-bottom-left-radius: 4px; }
  .pm-msg-row.sys .pm-msg-bubble { background: #e2e8f0; color: #475569; font-size: 11px; border-radius: 999px; padding: 4px 10px; }
  .pm-chat-footer {
    border-top: 1px solid #e2e8f0; padding: 10px; background: #fff; display: flex; gap: 6px; align-items: center;
  }
  .pm-chat-input {
    flex: 1; border: 1px solid #cbd5e1; border-radius: 10px; padding: 8px 10px; font-size: 14px; outline: none;
  }
  .pm-chat-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
  .pm-chat-send {
    background: #2563eb; color: #fff; border: none; border-radius: 10px;
    padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer;
  }
  .pm-chat-send:hover { background: #1d4ed8; }
  @media (max-width: 575.98px) {
    #pm-chat-fab { right: 14px; bottom: 14px; width: 50px; height: 50px; }
    #pm-chat-box { right: 10px; left: 10px; bottom: 72px; width: auto; max-width: none; height: 72vh; }
    .pm-chat-input { font-size: 16px; }
  }
</style>

<button id="pm-chat-fab" type="button" title="Suporte Online" aria-label="Abrir chat de suporte">
  <i class="fas fa-headset"></i>
  <span id="pm-chat-badge" style="display:<?= $pmSuporteNaoLidasInicial > 0 ? 'flex' : 'none' ?>;">
    <?= $pmSuporteNaoLidasInicial > 99 ? '99+' : $pmSuporteNaoLidasInicial ?>
  </span>
</button>

<div id="pm-chat-box" role="dialog" aria-label="Suporte Online">
  <div class="pm-chat-header">
    <div>
      <h4 id="pm-chat-title">Suporte Online</h4>
      <small id="pm-chat-subtitle">Fale direto com nossa equipe</small>
    </div>
    <div style="display:flex;gap:4px;">
      <button id="pm-chat-back" type="button" class="pm-chat-btn-icon" style="display:none;" title="Voltar"><i class="fas fa-arrow-left"></i></button>
      <button id="pm-chat-close" type="button" class="pm-chat-btn-icon" title="Fechar"><i class="fas fa-times"></i></button>
    </div>
  </div>

  <!-- Lista de Conversas -->
  <div id="pm-view-list" class="pm-chat-body">
    <button id="pm-btn-nova" type="button" class="pm-chat-send" style="width:100%;margin-bottom:10px;">
      <i class="fas fa-plus me-1"></i> Novo Atendimento
    </button>
    <div id="pm-conv-list" style="font-size:12px;color:#64748b;">Carregando conversas...</div>
  </div>

  <!-- Nova Conversa -->
  <form id="pm-view-new" class="pm-chat-body" style="display:none;">
    <div style="margin-bottom:10px;">
      <label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;color:#334155;">Assunto</label>
      <input id="pm-new-assunto" type="text" class="pm-chat-input" style="width:100%;" placeholder="Ex: Dúvida no PDV / Assinatura" required>
    </div>
    <div style="margin-bottom:10px;">
      <label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;color:#334155;">Mensagem</label>
      <textarea id="pm-new-msg" rows="4" class="pm-chat-input" style="width:100%;" placeholder="Descreva como podemos ajudar..." required></textarea>
    </div>
    <button type="submit" class="pm-chat-send" style="width:100%;">Iniciar Atendimento</button>
  </form>

  <!-- Mensagens -->
  <div id="pm-view-chat" style="display:none;flex:1;flex-direction:column;min-height:0;">
    <div id="pm-messages" class="pm-chat-body"></div>
    <form id="pm-chat-form" class="pm-chat-footer">
      <input id="pm-file" type="file" accept="image/*,.pdf" style="display:none;">
      <button id="pm-file-btn" type="button" class="pm-chat-btn-icon" style="color:#475569;" title="Anexar imagem ou PDF"><i class="fas fa-paperclip"></i></button>
      <input id="pm-msg-input" type="text" class="pm-chat-input" placeholder="Digite sua mensagem...">
      <button type="submit" class="pm-chat-send">Enviar</button>
    </form>
  </div>
</div>

<script>
(function () {
  const ENDPOINT = 'endpoint_suporte_manager.php';
  const fab = document.getElementById('pm-chat-fab');
  const badge = document.getElementById('pm-chat-badge');
  const box = document.getElementById('pm-chat-box');
  const btnClose = document.getElementById('pm-chat-close');
  const btnBack = document.getElementById('pm-chat-back');
  const titleEl = document.getElementById('pm-chat-title');
  const subtitleEl = document.getElementById('pm-chat-subtitle');

  const viewList = document.getElementById('pm-view-list');
  const viewNew = document.getElementById('pm-view-new');
  const viewChat = document.getElementById('pm-view-chat');
  const convListEl = document.getElementById('pm-conv-list');
  const messagesEl = document.getElementById('pm-messages');
  const msgInput = document.getElementById('pm-msg-input');
  const fileInput = document.getElementById('pm-file');

  let open = false;
  let activeConvId = null;

  function esc(str) {
    return String(str || '').replace(/[&<>"']/g, function (m) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
    });
  }

  function showView(name) {
    viewList.style.display = name === 'list' ? 'block' : 'none';
    viewNew.style.display = name === 'new' ? 'block' : 'none';
    viewChat.style.display = name === 'chat' ? 'flex' : 'none';
    btnBack.style.display = name === 'list' ? 'none' : 'inline-block';
    if (name === 'list') {
      activeConvId = null;
      titleEl.textContent = 'Suporte Online';
      subtitleEl.textContent = 'Fale direto com nossa equipe';
    }
  }

  async function fetchConversas() {
    try {
      const r = await fetch(ENDPOINT + '?acao=listar_conversas', { cache: 'no-store' });
      const data = await r.json();
      if (!data.ok) {
        if (open) convListEl.innerHTML = '<p style="color:#dc2626;">' + esc(data.erro || 'Suporte indisponível.') + '</p>';
        return;
      }
      const unread = Number(data.total_nao_lidas || 0);
      badge.textContent = unread > 99 ? '99+' : String(unread);
      badge.style.display = unread > 0 ? 'flex' : 'none';

      if (!open || activeConvId) return;
      const list = data.conversas || [];
      if (list.length === 0) {
        convListEl.innerHTML = '<p style="text-align:center;margin-top:20px;">Você ainda não abriu nenhum atendimento.</p>';
        return;
      }
      convListEl.innerHTML = list.map(function (c) {
        const unreadTag = c.nao_lidas_cliente > 0
          ? '<span style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 6px;font-size:10px;font-weight:700;">' + c.nao_lidas_cliente + '</span>'
          : '<span style="font-size:10px;color:#64748b;">' + esc(c.status) + '</span>';
        return '<button type="button" class="pm-chat-conv-item" data-id="' + c.id + '" data-assunto="' + esc(c.assunto) + '">'
          + '<div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">'
          + '<strong style="font-size:13px;color:#0f172a;">' + esc(c.assunto) + '</strong>' + unreadTag + '</div>'
          + '<div style="font-size:12px;color:#64748b;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">'
          + esc(c.ultima_mensagem_preview || '') + '</div></button>';
      }).join('');

      convListEl.querySelectorAll('.pm-chat-conv-item').forEach(function (btn) {
        btn.addEventListener('click', function () {
          activeConvId = Number(btn.getAttribute('data-id'));
          titleEl.textContent = btn.getAttribute('data-assunto') || 'Atendimento';
          subtitleEl.textContent = 'Conversa #' + activeConvId;
          showView('chat');
          fetchMensagens(true);
        });
      });
    } catch (e) {
      // silencioso em background
    }
  }

  async function fetchMensagens(scrollBottom) {
    if (!activeConvId) return;
    try {
      const r = await fetch(ENDPOINT + '?acao=listar_mensagens&conversa_id=' + activeConvId, { cache: 'no-store' });
      const data = await r.json();
      if (!data.ok) return;
      const msgs = data.mensagens || [];
      messagesEl.innerHTML = msgs.map(function (m) {
        const cls = m.remetente_tipo === 'SISTEMA' ? 'sys' : (m.remetente_tipo === 'CLIENTE' ? 'me' : 'other');
        let anexoHtml = '';
        if (m.anexo_url_completa || m.anexo_url) {
          const url = m.anexo_url_completa || m.anexo_url;
          if (/\.(png|jpe?g|webp|gif)$/i.test(url)) {
            anexoHtml = '<div style="margin-top:6px;"><a href="' + esc(url) + '" target="_blank" rel="noopener"><img src="' + esc(url) + '" style="max-width:100%;max-height:180px;border-radius:8px;"></a></div>';
          } else {
            anexoHtml = '<div style="margin-top:6px;"><a href="' + esc(url) + '" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;">Anexo: ' + esc(m.anexo_nome || 'Arquivo') + '</a></div>';
          }
        }
        const autor = cls === 'other' ? '<div style="font-size:10px;font-weight:700;color:#64748b;margin-bottom:2px;">' + esc(m.remetente_nome) + '</div>' : '';
        return '<div class="pm-msg-row ' + cls + '"><div class="pm-msg-bubble">' + autor + esc(m.conteudo) + anexoHtml + '</div></div>';
      }).join('');
      if (scrollBottom) {
        messagesEl.scrollTop = messagesEl.scrollHeight;
      }
    } catch (e) {
      // silencioso
    }
  }

  fab.addEventListener('click', function () {
    open = !open;
    box.style.display = open ? 'flex' : 'none';
    if (open) {
      if (!activeConvId) {
        showView('list');
        fetchConversas();
      } else {
        fetchMensagens(true);
      }
    }
  });

  btnClose.addEventListener('click', function () {
    open = false;
    box.style.display = 'none';
  });

  btnBack.addEventListener('click', function () {
    showView('list');
    fetchConversas();
  });

  document.getElementById('pm-btn-nova').addEventListener('click', function () {
    titleEl.textContent = 'Novo Atendimento';
    subtitleEl.textContent = 'Descreva sua solicitação';
    showView('new');
  });

  viewNew.addEventListener('submit', async function (e) {
    e.preventDefault();
    const fd = new FormData();
    fd.append('acao', 'criar_conversa');
    fd.append('assunto', document.getElementById('pm-new-assunto').value.trim());
    fd.append('mensagem', document.getElementById('pm-new-msg').value.trim());
    const r = await fetch(ENDPOINT, { method: 'POST', body: fd });
    const data = await r.json();
    if (data.ok && data.conversa) {
      document.getElementById('pm-new-assunto').value = '';
      document.getElementById('pm-new-msg').value = '';
      activeConvId = data.conversa.id;
      titleEl.textContent = data.conversa.assunto;
      subtitleEl.textContent = 'Conversa #' + activeConvId;
      showView('chat');
      fetchMensagens(true);
    }
  });

  document.getElementById('pm-file-btn').addEventListener('click', function () { fileInput.click(); });

  document.getElementById('pm-chat-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!activeConvId) return;
    const text = msgInput.value.trim();
    const file = fileInput.files[0];
    if (!text && !file) return;

    const fd = new FormData();
    fd.append('acao', 'enviar_mensagem');
    fd.append('conversa_id', String(activeConvId));
    fd.append('conteudo', text);
    if (file) fd.append('anexo', file);

    msgInput.value = '';
    fileInput.value = '';
    await fetch(ENDPOINT, { method: 'POST', body: fd });
    await fetchMensagens(true);
  });

  // Evita requisição imediata no carregamento da página (badge inicial já veio da licença).
  // Com o chat aberto: atualiza a cada 5s; com o chat fechado: checa a cada 45s (e pausa com aba oculta).
  let ultimoCheckFechado = Date.now();
  setInterval(function () {
    if (document.hidden) return;
    if (open && activeConvId) {
      fetchMensagens(false);
    } else if (open) {
      fetchConversas();
    } else if (Date.now() - ultimoCheckFechado >= 45000) {
      ultimoCheckFechado = Date.now();
      fetchConversas();
    }
  }, 5000);
})();
</script>
