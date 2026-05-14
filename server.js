const express = require("express");
const cors = require("cors");
const fs = require("fs");
const path = require("path");

const app = express();
app.use(cors());
app.use(express.json());

const FCM_SERVER_KEY = "AAAA-i4qfL0:APA91bF9f1wXqYF1c0F-P_QjI9k4a2-tq_M_2x0y-0w2m9v3j4e5c6b7a8d9e0f";
const FCM_ENDPOINT = "https://fcm.googleapis.com/fcm/send";
const TOKENS_FILE = path.join(__dirname, "device_tokens.json");
const LOG_FILE = path.join(__dirname, "notify.log");

function log(msg) {
  const ts = new Date().toISOString();
  const line = `[${ts}] ${msg}\n`;
  console.log(line.trim());
  try { fs.appendFileSync(LOG_FILE, line); } catch {}
}

function getTokens() {
  try {
    if (fs.existsSync(TOKENS_FILE)) {
      return JSON.parse(fs.readFileSync(TOKENS_FILE, "utf8")).tokens || [];
    }
  } catch {}
  return [];
}

function saveToken(token, device) {
  let data = { tokens: [], updated: new Date().toISOString() };
  try {
    if (fs.existsSync(TOKENS_FILE)) {
      data = JSON.parse(fs.readFileSync(TOKENS_FILE, "utf8"));
    }
  } catch {}
  if (!data.tokens) data.tokens = [];

  const exists = data.tokens.some((t) => t.token === token);
  if (!exists) {
    data.tokens.push({ token, device: device || {}, added: new Date().toISOString() });
    fs.writeFileSync(TOKENS_FILE, JSON.stringify(data, null, 2));
    log("New device token registered");
  }
  return !exists;
}

async function sendFCM(tokens, title, body, data = {}) {
  if (!tokens.length) {
    log("No tokens to send");
    return { success: false, reason: "No tokens", sent: 0, failed: 0 };
  }

  let sent = 0, failed = 0;

  for (const t of tokens) {
    try {
      const payload = {
        to: t.token,
        notification: {
          title,
          body,
          icon: "ic_notification",
          color: "#D4AF37",
          sound: "default"
        },
        data: {
          ...data,
          click_action: "OPEN_PRODUCT",
          type: "new_product"
        }
      };

      const res = await fetch(FCM_ENDPOINT, {
        method: "POST",
        headers: {
          Authorization: `key=${FCM_SERVER_KEY}`,
          "Content-Type": "application/json"
        },
        body: JSON.stringify(payload)
      });

      const result = await res.json();
      if (res.ok && result.success > 0) {
        sent++;
      } else {
        failed++;
        log(`FCM fail for token ${t.token.slice(0, 20)}... ${JSON.stringify(result)}`);
      }
    } catch (err) {
      failed++;
      log(`FCM error: ${err.message}`);
    }
  }

  log(`Notification sent: ${sent} success, ${failed} failed`);
  return { success: sent > 0, sent, failed };
}

// Health check
app.get("/", (req, res) => {
  res.json({
    status: "ok",
    service: "QTech Push Notification Server",
    version: "1.0.0",
    tokens_registered: getTokens().length,
    timestamp: new Date().toISOString()
  });
});

// Status
app.get("/action", (req, res) => {
  const action = req.query.action;
  if (action === "status") {
    const tokens = getTokens();
    return res.json({
      total_tokens: tokens.length,
      tokens: tokens.map((t) => ({
        added: t.added,
        device: t.device || "unknown"
      }))
    });
  }
  res.json({ error: "Unknown action" });
});

// Register device token
app.post("/action", (req, res) => {
  const action = req.query.action;
  const { token, device } = req.body;

  if (action === "register") {
    if (!token) return res.status(400).json({ error: "Token is required" });
    const saved = saveToken(token, device);
    return res.json({
      success: true,
      message: saved ? "Token registered" : "Token already exists",
      total_tokens: getTokens().length
    });
  }

  if (action === "test") {
    const { title, body, data } = req.body;
    const tokens = getTokens();
    sendFCM(tokens, title || "Test Notification", body || "Hello from QTech!", data || {}).then((result) => {
      res.json(result);
    });
    return;
  }

  res.status(404).json({ error: "Unknown action" });
});

// WooCommerce Webhook
app.post("/", async (req, res) => {
  try {
    const product = req.body;
    log(`Received webhook for product ID: ${product.id || "unknown"}`);

    const productName = product.name || "منتج جديد";
    const productPrice = product.price || "";
    const priceText = productPrice ? `${parseFloat(productPrice).toFixed(2)} ر.س` : "";
    const productImage = product.images?.[0]?.src || "";
    const productUrl = product.permalink || "";
    const categories = (product.categories || []).map((c) => c.name).join(",");

    const title = "منتج جديد في كيوتك";
    const body = productName + (priceText ? ` - ${priceText}` : "");

    const data = {
      product_id: String(product.id || ""),
      product_name: productName,
      product_price: productPrice,
      product_image: productImage,
      product_url: productUrl,
      categories,
      timestamp: new Date().toISOString()
    };

    const tokens = getTokens();
    const result = await sendFCM(tokens, title, body, data);
    log(`Webhook done for ${productName}: ${JSON.stringify(result)}`);

    res.json({
      success: true,
      message: "Notification processed",
      product: productName,
      result
    });
  } catch (err) {
    log(`Webhook error: ${err.message}`);
    res.status(500).json({ error: err.message });
  }
});

// Webhook fallback for GET
app.get("/webhook", (req, res) => {
  res.json({
    message: "QTech Webhook endpoint ready. WooCommerce will POST here when products are published."
  });
});

const PORT = process.env.PORT || 3000;
app.listen(PORT, () => {
  console.log(`QTech Notification Server running on port ${PORT}`);
});

module.exports = app;