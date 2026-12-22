<?php
/**
 * components/suporte_chat_widget.php
 * Widget flutuante de Chat de Suporte conectado ao Portal Manager via endpoint_suporte_manager.php.
 * Inclui isolamento por usuário logado, badge pulsante de não lidas, pop-up flutuante e som discreto.
 */
$pmUsuarioSessaoChave = (string)($_SESSION['user_id'] ?? $_SESSION['username'] ?? 'anon');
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
  #pm-chat-fab.pm-has-unread {
    animation: pmFabPulse 1.8s infinite;
  }
  @keyframes pmFabPulse {
    0%   { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.65), 0 10px 26px rgba(37, 99, 235, 0.35); }
    70%  { box-shadow: 0 0 0 14px rgba(239, 68, 68, 0), 0 10px 26px rgba(37, 99, 235, 0.35); }
    100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0), 0 10px 26px rgba(37, 99, 235, 0.35); }
  }
  #pm-chat-badge {
    position: absolute; top: -5px; right: -5px;
    min-width: 22px; height: 22px; padding: 0 6px; border-radius: 9999px;
    background: #ef4444; color: #fff; font-size: 11px; font-weight: 800;
    display: none; align-items: center; justify-content: center;
    border: 2px solid #fff;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.5);
  }

  /* Pop-up de aviso de nova resposta do suporte */
  #pm-chat-toast {
    position: fixed; right: 20px; bottom: 86px; z-index: 1044;
    width: 330px; max-width: calc(100vw - 24px);
    background: #ffffff; border: 1px solid #dbe4f0;
    border-left: 4px solid #2563eb;
    border-radius: 14px;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.22);
    padding: 12px 14px;
    display: none;
    font-family: "Public Sans", system-ui, -apple-system, sans-serif;
    animation: pmToastSlideIn .25s ease-out;
  }
  @keyframes pmToastSlideIn {
    from { opacity: 0; transform: translateY(12px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
  }
  .pm-toast-top {
    display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;
  }
  .pm-toast-title {
    display: flex; align-items: center; gap: 6px;
    font-size: 13px; font-weight: 700; color: #0f172a;
  }
  .pm-toast-dot {
    width: 8px; height: 8px; border-radius: 9999px; background: #ef4444; flex-shrink: 0;
  }
  .pm-toast-close {
    background: transparent; border: none; color: #94a3b8; cursor: pointer;
    font-size: 14px; padding: 2px 5px; border-radius: 6px; line-height: 1;
  }
  .pm-toast-close:hover { background: #f1f5f9; color: #475569; }
  .pm-toast-subject {
    font-size: 12px; font-weight: 600; color: #1d4ed8; margin-top: 4px;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .pm-toast-preview {
    font-size: 12px; color: #475569; margin-top: 3px; line-height: 1.4;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .pm-toast-actions {
    margin-top: 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px;
  }
  .pm-toast-btn {
    background: #2563eb; color: #fff; border: none; border-radius: 8px;
    padding: 6px 12px; font-size: 12px; font-weight: 600; cursor: pointer;
  }
  .pm-toast-btn:hover { background: #1d4ed8; }
  .pm-toast-count {
    font-size: 11px; font-weight: 700; color: #dc2626;
    background: rgba(239, 68, 68, 0.1); padding: 2px 8px; border-radius: 9999px;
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
  .pm-chat-conv-item.pm-conv-unread {
    border-color: #93c5fd; background: #eff6ff;
  }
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
    #pm-chat-toast { right: 10px; left: 10px; bottom: 72px; width: auto; max-width: none; }
    #pm-chat-box { right: 10px; left: 10px; bottom: 72px; width: auto; max-width: none; height: 72vh; }
    .pm-chat-input { font-size: 16px; }
  }
</style>

<!-- Pop-up flutuante de nova mensagem do suporte -->
<div id="pm-chat-toast" role="status" aria-live="polite">
  <div class="pm-toast-top">
    <div class="pm-toast-title">
      <span class="pm-toast-dot"></span>
      <span>Nova resposta do Suporte</span>
    </div>
    <button id="pm-toast-close" type="button" class="pm-toast-close" title="Fechar aviso" aria-label="Fechar aviso">
      <i class="fas fa-times"></i>
    </button>
  </div>
  <div id="pm-toast-subject" class="pm-toast-subject">Atendimento</div>
  <div id="pm-toast-preview" class="pm-toast-preview">Você recebeu uma nova mensagem da equipe de suporte.</div>
  <div class="pm-toast-actions">
    <span id="pm-toast-count" class="pm-toast-count">1 não lida</span>
    <button id="pm-toast-open" type="button" class="pm-toast-btn">
      <i class="fas fa-comments me-1"></i>Ver mensagem
    </button>
  </div>
</div>

<button id="pm-chat-fab" type="button" title="Suporte Online" aria-label="Abrir chat de suporte">
  <i class="fas fa-headset"></i>
  <span id="pm-chat-badge" style="display:none;">0</span>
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
    <div id="pm-chat-err" style="display:none;background:#fef2f2;color:#b91c1c;border-top:1px solid #fecaca;padding:6px 10px;font-size:12px;"></div>
    <form id="pm-chat-form" class="pm-chat-footer">
      <input id="pm-file" type="file" accept="image/*,.pdf" style="display:none;">
      <button id="pm-file-btn" type="button" class="pm-chat-btn-icon" style="color:#475569;" title="Anexar imagem ou PDF"><i class="fas fa-paperclip"></i></button>
      <input id="pm-msg-input" type="text" class="pm-chat-input" placeholder="Digite sua mensagem...">
      <button id="pm-send-btn" type="submit" class="pm-chat-send">Enviar</button>
    </form>
  </div>
</div>

<script>
(function () {
  const ENDPOINT = 'endpoint_suporte_manager.php';
  const STORAGE_DISMISS_KEY = 'pm_suporte_toast_dismissed_' + <?= json_encode($pmUsuarioSessaoChave) ?>;

  const fab = document.getElementById('pm-chat-fab');
  const badge = document.getElementById('pm-chat-badge');
  const box = document.getElementById('pm-chat-box');
  const btnClose = document.getElementById('pm-chat-close');
  const btnBack = document.getElementById('pm-chat-back');
  const titleEl = document.getElementById('pm-chat-title');
  const subtitleEl = document.getElementById('pm-chat-subtitle');

  const toastEl = document.getElementById('pm-chat-toast');
  const toastClose = document.getElementById('pm-toast-close');
  const toastOpen = document.getElementById('pm-toast-open');
  const toastSubject = document.getElementById('pm-toast-subject');
  const toastPreview = document.getElementById('pm-toast-preview');
  const toastCount = document.getElementById('pm-toast-count');

  const viewList = document.getElementById('pm-view-list');
  const viewNew = document.getElementById('pm-view-new');
  const viewChat = document.getElementById('pm-view-chat');
  const convListEl = document.getElementById('pm-conv-list');
  const messagesEl = document.getElementById('pm-messages');
  const chatErrEl = document.getElementById('pm-chat-err');
  const msgInput = document.getElementById('pm-msg-input');
  const fileInput = document.getElementById('pm-file');
  const sendBtn = document.getElementById('pm-send-btn');

  let open = false;
  let activeConvId = null;
  let ultimoTotalNaoLidas = 0;
  let jaCarregouPrimeiraVez = false;
  let ultimaAssinaturaAviso = '';
  let conversaComNaoLida = null;
  let ultimaMsgIdRenderizada = 0;
  let totalMsgsRenderizadas = 0;

  function esc(str) {
    return String(str || '').replace(/[&<>"']/g, function (m) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
    });
  }

  function tocarSomDiscreto() {
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const now = ctx.currentTime;
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(660, now);
      osc.frequency.exponentialRampToValueAtTime(880, now + 0.12);
      gain.gain.setValueAtTime(0.001, now);
      gain.gain.exponentialRampToValueAtTime(0.08, now + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.25);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start(now);
      osc.stop(now + 0.26);
    } catch (e) {
      // navegador pode bloquear áudio antes de interação do usuário
    }
  }

  function atualizarBadge(unread) {
    badge.textContent = unread > 99 ? '99+' : String(unread);
    badge.style.display = unread > 0 ? 'flex' : 'none';
    if (unread > 0) {
      fab.classList.add('pm-has-unread');
    } else {
      fab.classList.remove('pm-has-unread');
      toastEl.style.display = 'none';
    }
  }

  function mostrarToast(unread, conv) {
    if (open || unread <= 0) {
      toastEl.style.display = 'none';
      return;
    }
    const assinatura = String(unread) + '|' + (conv ? (conv.id + '|' + (conv.ultima_mensagem_em || '')) : '');
    let dismissed = '';
    try {
      dismissed = sessionStorage.getItem(STORAGE_DISMISS_KEY) || '';
    } catch (e) {
      // ignora
    }
    if (dismissed === assinatura) return;

    ultimaAssinaturaAviso = assinatura;
    conversaComNaoLida = conv || null;

    toastSubject.textContent = conv && conv.assunto ? conv.assunto : 'Atendimento de Suporte';
    toastPreview.textContent = conv && conv.ultima_mensagem_preview
      ? conv.ultima_mensagem_preview
      : 'Você recebeu uma nova resposta da equipe de suporte.';
    toastCount.textContent = unread === 1 ? '1 mensagem não lida' : (unread + ' mensagens não lidas');
    toastEl.style.display = 'block';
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

  function abrirConversa(convId, assunto) {
    open = true;
    toastEl.style.display = 'none';
    box.style.display = 'flex';
    activeConvId = Number(convId);
    ultimaMsgIdRenderizada = 0;
    totalMsgsRenderizadas = 0;
    titleEl.textContent = assunto || 'Atendimento';
    subtitleEl.textContent = 'Conversa #' + activeConvId;
    showView('chat');
    fetchMensagens(true).then(function () {
      // Atualiza contador de não lidas após abrir e marcar como lida no servidor
      fetchConversas(false);
    });
  }

  async function fetchConversas(permitirSom) {
    try {
      const r = await fetch(ENDPOINT + '?acao=listar_conversas', { cache: 'no-store' });
      const data = await r.json();
      if (!data.ok) {
        if (open) convListEl.innerHTML = '<p style="color:#dc2626;">' + esc(data.erro || 'Suporte indisponível.') + '</p>';
        return;
      }

      const list = data.conversas || [];
      const unread = Number(data.total_nao_lidas || 0);
      const chegouNova = jaCarregouPrimeiraVez && (unread > ultimoTotalNaoLidas);
      ultimoTotalNaoLidas = unread;
      jaCarregouPrimeiraVez = true;

      atualizarBadge(unread);

      const primeiraNaoLida = list.find(function (c) {
        return Number(c.nao_lidas_cliente || 0) > 0 && c.status !== 'RESOLVIDO';
      }) || list[0] || null;

      if (unread > 0 && !open) {
        mostrarToast(unread, primeiraNaoLida);
        if (permitirSom && chegouNova) {
          tocarSomDiscreto();
        }
      }

      if (!open || activeConvId) return;

      if (list.length === 0) {
        convListEl.innerHTML = '<p style="text-align:center;margin-top:20px;">Você ainda não abriu nenhum atendimento.</p>';
        return;
      }
      convListEl.innerHTML = list.map(function (c) {
        const naoLidas = Number(c.nao_lidas_cliente || 0);
        const unreadTag = naoLidas > 0
          ? '<span style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:10px;font-weight:700;">' + naoLidas + ' nova' + (naoLidas > 1 ? 's' : '') + '</span>'
          : '<span style="font-size:10px;color:#64748b;">' + esc(c.status) + '</span>';
        return '<button type="button" class="pm-chat-conv-item ' + (naoLidas > 0 ? 'pm-conv-unread' : '') + '" data-id="' + c.id + '" data-assunto="' + esc(c.assunto) + '">'
          + '<div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">'
          + '<strong style="font-size:13px;color:#0f172a;">' + esc(c.assunto) + '</strong>' + unreadTag + '</div>'
          + '<div style="font-size:12px;color:#64748b;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">'
          + esc(c.ultima_mensagem_preview || '') + '</div></button>';
      }).join('');

      convListEl.querySelectorAll('.pm-chat-conv-item').forEach(function (btn) {
        btn.addEventListener('click', function () {
          abrirConversa(btn.getAttribute('data-id'), btn.getAttribute('data-assunto'));
        });
      });
    } catch (e) {
      // silencioso em background
    }
  }

  function rolarParaFinal() {
    messagesEl.scrollTop = messagesEl.scrollHeight;
    requestAnimationFrame(function () {
      messagesEl.scrollTop = messagesEl.scrollHeight;
    });
  }

  async function fetchMensagens(scrollBottom) {
    if (!activeConvId) return;
    const convSolicitada = activeConvId;
    try {
      const r = await fetch(ENDPOINT + '?acao=listar_mensagens&conversa_id=' + convSolicitada, { cache: 'no-store' });
      const data = await r.json();
      if (!data.ok || convSolicitada !== activeConvId) return;
      const msgs = data.mensagens || [];
      const ultimaMsg = msgs.length > 0 ? msgs[msgs.length - 1] : null;
      const novoUltimoId = ultimaMsg ? Number(ultimaMsg.id || 0) : 0;
      const mudouConteudo = (novoUltimoId !== ultimaMsgIdRenderizada) || (msgs.length !== totalMsgsRenderizadas);

      if (!mudouConteudo) {
        if (scrollBottom) rolarParaFinal();
        return;
      }

      const jaTinhaRenderizado = ultimaMsgIdRenderizada > 0;
      const chegouNovaMsg = jaTinhaRenderizado && novoUltimoId > ultimaMsgIdRenderizada;
      const ultimaEhSuporte = Boolean(ultimaMsg && ultimaMsg.remetente_tipo === 'ADMIN');

      ultimaMsgIdRenderizada = novoUltimoId;
      totalMsgsRenderizadas = msgs.length;

      messagesEl.innerHTML = msgs.map(function (m) {
        const cls = m.remetente_tipo === 'SISTEMA' ? 'sys' : (m.remetente_tipo === 'CLIENTE' ? 'me' : 'other');
        let anexoHtml = '';
        if (m.anexo_url_completa || m.anexo_url) {
          const url = m.anexo_url_completa || m.anexo_url;
          if (/\.(png|jpe?g|webp|gif)$/i.test(url)) {
            anexoHtml = '<div style="margin-top:6px;"><a href="' + esc(url) + '" target="_blank" rel="noopener"><img src="' + esc(url) + '" class="pm-msg-img" style="max-width:100%;max-height:180px;border-radius:8px;"></a></div>';
          } else {
            anexoHtml = '<div style="margin-top:6px;"><a href="' + esc(url) + '" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;">Anexo: ' + esc(m.anexo_nome || 'Arquivo') + '</a></div>';
          }
        }
        const autor = cls === 'other' ? '<div style="font-size:10px;font-weight:700;color:#64748b;margin-bottom:2px;">' + esc(m.remetente_nome) + '</div>' : '';
        return '<div class="pm-msg-row ' + cls + '"><div class="pm-msg-bubble">' + autor + esc(m.conteudo) + anexoHtml + '</div></div>';
      }).join('');

      if (scrollBottom || chegouNovaMsg) {
        rolarParaFinal();
        // Caso a nova mensagem tenha imagem, reajusta o scroll após o carregamento da imagem
        messagesEl.querySelectorAll('img.pm-msg-img').forEach(function (img) {
          img.addEventListener('load', rolarParaFinal, { once: true });
        });
      }

      if (chegouNovaMsg && ultimaEhSuporte) {
        tocarSomDiscreto();
      }
    } catch (e) {
      // silencioso
    }
  }

  fab.addEventListener('click', function () {
    open = !open;
    if (open) {
      toastEl.style.display = 'none';
      box.style.display = 'flex';
      if (!activeConvId) {
        showView('list');
        fetchConversas(false);
      } else {
        fetchMensagens(true);
      }
    } else {
      box.style.display = 'none';
    }
  });

  toastClose.addEventListener('click', function () {
    toastEl.style.display = 'none';
    try {
      if (ultimaAssinaturaAviso) sessionStorage.setItem(STORAGE_DISMISS_KEY, ultimaAssinaturaAviso);
    } catch (e) {
      // ignora
    }
  });

  toastOpen.addEventListener('click', function () {
    if (conversaComNaoLida && conversaComNaoLida.id) {
      abrirConversa(conversaComNaoLida.id, conversaComNaoLida.assunto);
    } else {
      open = true;
      toastEl.style.display = 'none';
      box.style.display = 'flex';
      showView('list');
      fetchConversas(false);
    }
  });

  btnClose.addEventListener('click', function () {
    open = false;
    box.style.display = 'none';
  });

  btnBack.addEventListener('click', function () {
    showView('list');
    fetchConversas(false);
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
      abrirConversa(data.conversa.id, data.conversa.assunto);
    }
  });

  document.getElementById('pm-file-btn').addEventListener('click', function () { fileInput.click(); });

  document.getElementById('pm-chat-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!activeConvId) return;
    const text = msgInput.value.trim();
    const file = fileInput.files[0];
    if (!text && !file) return;

    chatErrEl.style.display = 'none';
    sendBtn.disabled = true;
    sendBtn.textContent = '...';

    const fd = new FormData();
    fd.append('acao', 'enviar_mensagem');
    fd.append('conversa_id', String(activeConvId));
    fd.append('conteudo', text);
    if (file) fd.append('anexo', file);

    try {
      const r = await fetch(ENDPOINT, { method: 'POST', body: fd });
      const data = await r.json();
      if (!r.ok || !data.ok) {
        chatErrEl.textContent = data.erro || 'Não foi possível enviar a mensagem. Tente novamente.';
        chatErrEl.style.display = 'block';
        return;
      }
      msgInput.value = '';
      fileInput.value = '';
      await fetchMensagens(true);
    } catch (err) {
      chatErrEl.textContent = 'Erro de conexão ao enviar mensagem.';
      chatErrEl.style.display = 'block';
    } finally {
      sendBtn.disabled = false;
      sendBtn.textContent = 'Enviar';
      msgInput.focus();
    }
  });

  // Checagem inicial não-bloqueante (400ms após abrir a tela) trazendo apenas os chamados deste usuário
  setTimeout(function () {
    if (!document.hidden) fetchConversas(false);
  }, 400);

  // Checa imediatamente quando o usuário volta para a aba do AtendeAí
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      if (open && activeConvId) fetchMensagens(false);
      else fetchConversas(true);
    }
  });

  // Chat aberto: a cada 4s; chat fechado: a cada 12s (endpoint libera session lock, não trava a navegação)
  let ultimoCheckFechado = Date.now();
  setInterval(function () {
    if (document.hidden) return;
    if (open && activeConvId) {
      fetchMensagens(false);
    } else if (open) {
      fetchConversas(false);
    } else if (Date.now() - ultimoCheckFechado >= 12000) {
      ultimoCheckFechado = Date.now();
      fetchConversas(true);
    }
  }, 4000);
})();
</script>
