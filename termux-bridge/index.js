import 'dotenv/config'
import makeWASocket, {
  Browsers,
  DisconnectReason,
  useMultiFileAuthState
} from '@whiskeysockets/baileys'
import qrcode from 'qrcode-terminal'

const API_BASE = (process.env.NOON_API_BASE || '').replace(/\/$/, '')
const BRIDGE_TOKEN = process.env.NOON_BRIDGE_TOKEN || ''
const AUTH_DIR = process.env.WA_AUTH_DIR || './auth_info_baileys'
const POLL_MS = Math.max(3000, Number(process.env.POLL_MS || 5000))

if (!API_BASE || !BRIDGE_TOKEN) {
  console.error('اضبط NOON_API_BASE و NOON_BRIDGE_TOKEN داخل ملف .env أولاً.')
  process.exit(1)
}

let socket
let connected = false
let polling = false
let reconnectTimer
let stopped = false

async function api(path, options = {}) {
  const response = await fetch(API_BASE + path, {
    ...options,
    headers: {
      Authorization: `Bearer ${BRIDGE_TOKEN}`,
      'Content-Type': 'application/json',
      ...(options.headers || {})
    },
    signal: AbortSignal.timeout(20000)
  })
  const data = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(data.error || `HTTP ${response.status}`)
  return data
}

function normalizePhone(value) {
  let phone = String(value || '').replace(/\D/g, '')
  if (phone.startsWith('00')) phone = phone.slice(2)
  if (phone.startsWith('0')) phone = '966' + phone.slice(1)
  else if (phone.startsWith('5')) phone = '966' + phone
  return phone
}

async function acknowledge(id, success, error = '') {
  try {
    await api('/whatsapp-bridge/ack', {
      method: 'POST',
      body: JSON.stringify({ id, success, error: String(error).slice(0, 180) })
    })
  } catch (e) {
    console.error('تعذر تأكيد المهمة للخادم:', e.message)
  }
}

async function processQueue() {
  if (!connected || polling || !socket) return
  polling = true
  try {
    const result = await api('/whatsapp-bridge/jobs')
    for (const job of (result.jobs || [])) {
      const phone = normalizePhone(job.phone)
      if (!/^\d{10,15}$/.test(phone)) {
        await acknowledge(job.id, false, 'Invalid phone number')
        continue
      }
      try {
        await socket.sendMessage(`${phone}@s.whatsapp.net`, { text: job.message })
        console.log(`تم إرسال رسالة التحقق للمهمة #${job.id}`)
        await acknowledge(job.id, true)
      } catch (e) {
        console.error(`فشل إرسال المهمة #${job.id}:`, e.message)
        await acknowledge(job.id, false, e.message)
      }
    }
  } catch (e) {
    console.error('تعذر الاتصال بواجهة نُون:', e.message)
  } finally {
    polling = false
  }
}

async function connect() {
  if (stopped) return
  const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR)
  socket = makeWASocket({
    auth: state,
    browser: Browsers.android('NooN Termux'),
    markOnlineOnConnect: false,
    syncFullHistory: false
  })

  socket.ev.on('creds.update', saveCreds)
  socket.ev.on('connection.update', ({ connection, lastDisconnect, qr }) => {
    if (qr) {
      console.log('\nامسح رمز QR من واتساب > الأجهزة المرتبطة > ربط جهاز:\n')
      qrcode.generate(qr, { small: true })
    }
    if (connection === 'open') {
      connected = true
      console.log('تم ربط واتساب بنجاح. جسر نُون يعمل الآن.')
      processQueue()
    }
    if (connection === 'close') {
      connected = false
      const code = lastDisconnect?.error?.output?.statusCode
      if (code === DisconnectReason.loggedOut) {
        console.error('تم تسجيل خروج الجهاز المرتبط. احذف مجلد الجلسة وأعد الربط عند الحاجة.')
        return
      }
      clearTimeout(reconnectTimer)
      reconnectTimer = setTimeout(() => connect().catch(console.error), 4000)
    }
  })
}

setInterval(processQueue, POLL_MS)
process.on('SIGINT', () => {
  stopped = true
  clearTimeout(reconnectTimer)
  console.log('\nتم إيقاف جسر نُون.')
  process.exit(0)
})
process.on('SIGTERM', () => {
  stopped = true
  process.exit(0)
})

connect().catch(error => {
  console.error('تعذر تشغيل جسر واتساب:', error)
  process.exit(1)
})
