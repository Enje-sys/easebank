const http = require('http');
const fs = require('fs');
const { MongoClient } = require('mongodb');

const cfgText = fs.readFileSync(__dirname + '/config.php', 'utf8');
const uriMatch = cfgText.match(/'mongo_uri'\s*=>\s*'([^']+)'/);
const client = new MongoClient(uriMatch[1]);

async function start() {
  await client.connect();
  const col = client.db('easebank').collection('activity_logs');
  console.log('Connected to MongoDB Atlas (easebank.activity_logs)');

  http.createServer(async (req, res) => {
    res.setHeader('Content-Type', 'application/json');
    if (req.method === 'POST' && req.url === '/log') {
      let body = '';
      req.on('data', c => body += c);
      req.on('end', async () => {
        try {
          const doc = JSON.parse(body);
          doc.timestamp = new Date();
          const r = await col.insertOne(doc);
          res.end(JSON.stringify({ success: true, insertedId: r.insertedId }));
        } catch (e) { res.statusCode = 500; res.end(JSON.stringify({ success: false })); }
      });
    } else if (req.method === 'GET' && req.url.startsWith('/logs')) {
      try {
        const u = new URL(req.url, 'http://localhost');
        const userId = Number(u.searchParams.get('user_id') || 0);
        const docs = await col.find(userId > 0 ? { user_id: userId } : {}).sort({ timestamp: -1 }).limit(50).toArray();
        res.end(JSON.stringify({ success: true, activity: docs }));
      } catch (e) { res.statusCode = 500; res.end(JSON.stringify({ success: false })); }
    } else { res.statusCode = 404; res.end('{}'); }
  }).listen(3001, '127.0.0.1', () => console.log('Atlas bridge listening on http://127.0.0.1:3001'));
}
start().catch(e => { console.error(e.message); process.exit(1); });