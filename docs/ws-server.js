/**
 * Servidor WebSocket OPCIONAL do RPSGA (serviço independente do WordPress).
 *
 *   npm install ws
 *   RPSGA_WS_SECRET='mesmo-segredo-das-configuracoes' PORT=8090 node ws-server.js
 *
 * - Painéis conectam em ws(s)://SEU-HOST:PORT/  (somente recebem avisos).
 * - O WordPress publica com  POST http://SEU-HOST:PORT/publish  e o cabeçalho
 *   "Authorization: Bearer <segredo>" (configurado em Configurações > Técnicas).
 * - O aviso repassado é mínimo: {"type":"call","unit_id":N,"department_id":N}.
 *   Nenhum dado pessoal passa por aqui; os painéis consultam o feed no WordPress.
 *
 * Em produção, publique atrás de HTTPS/WSS (proxy reverso) e deixe /publish
 * acessível só ao servidor do WordPress (firewall ou rede privada).
 */
'use strict';

const http = require('http');
const crypto = require('crypto');
const { WebSocketServer, WebSocket } = require('ws');

const SECRET = process.env.RPSGA_WS_SECRET || '';
const PORT = parseInt(process.env.PORT || '8090', 10);
const HOST = process.env.HOST || '0.0.0.0';
const MAX_BODY = 1024;

if (!SECRET || SECRET.length < 8) {
	console.error('Defina RPSGA_WS_SECRET com pelo menos 8 caracteres.');
	process.exit(1);
}

function authorized(header) {
	const expected = Buffer.from('Bearer ' + SECRET);
	const given = Buffer.from(String(header || ''));
	return given.length === expected.length && crypto.timingSafeEqual(given, expected);
}

const server = http.createServer((req, res) => {
	const send = (code, body) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(body)); };

	if (req.method === 'GET' && req.url === '/health') { return send(200, { ok: true, clients: wss.clients.size }); }
	if (req.method !== 'POST' || req.url !== '/publish') { return send(404, { error: 'not found' }); }
	if (!authorized(req.headers.authorization)) { return send(401, { error: 'unauthorized' }); }

	let size = 0;
	const chunks = [];
	req.on('data', (c) => {
		size += c.length;
		if (size > MAX_BODY) { send(413, { error: 'too large' }); req.destroy(); return; }
		chunks.push(c);
	});
	req.on('end', () => {
		if (res.writableEnded) { return; }
		let msg;
		try { msg = JSON.parse(Buffer.concat(chunks).toString('utf8')); } catch (e) { return send(400, { error: 'invalid json' }); }
		if (!msg || msg.type !== 'call') { return send(400, { error: 'invalid message' }); }

		const out = JSON.stringify({ type: 'call', unit_id: parseInt(msg.unit_id, 10) || 0, department_id: parseInt(msg.department_id, 10) || 0 });
		let delivered = 0;
		wss.clients.forEach((c) => { if (c.readyState === WebSocket.OPEN) { c.send(out); delivered++; } });
		send(200, { delivered });
	});
});

const wss = new WebSocketServer({ server, maxPayload: 256 });
wss.on('connection', (ws) => {
	ws.isAlive = true;
	ws.on('pong', () => { ws.isAlive = true; });
	ws.on('message', () => {});   // clientes não enviam nada: ignorado
	ws.on('error', () => {});
});

// Mantém conexões vivas e remove as mortas (TVs que perderam rede).
setInterval(() => {
	wss.clients.forEach((ws) => {
		if (!ws.isAlive) { return ws.terminate(); }
		ws.isAlive = false;
		ws.ping();
	});
}, 30000).unref();

if (require.main === module) {
	server.listen(PORT, HOST, () => console.log('RPSGA WebSocket em ' + HOST + ':' + PORT));
}
module.exports = { server, wss };
