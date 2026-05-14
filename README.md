# QTech Store - Push Notification Backend Setup

## Step 1: Upload notify.php to your server

1. Go to your hosting (cPanel, FileZilla, or file manager)
2. Navigate to your website root: `/public_html/` or `/www/`
3. Upload the file: `backend/notify.php`
4. Make sure it's accessible at: `https://q-tech-store.com/notify.php`

Test it by visiting: `https://q-tech-store.com/notify.php`

You should see:
```json
{"status":"ok","service":"QTech Push Notification Server","version":"1.0.0","tokens_registered":0}
```

## Step 2: Create WooCommerce Webhook

1. Go to your WordPress admin: `https://q-tech-store.com/wp-admin`
2. Go to: **WooCommerce → Settings → Advanced → Webhooks**
3. Click **Add webhook**
4. Fill in:
   - **Name**: QTech New Product Notification
   - **Topic**: Product created
   - **Delivery URL**: `https://q-tech-store.com/notify.php`
   - **API User**: Create or select an API user with permissions
5. Click **Save webhook**

Also add another webhook for **Product updated** (same URL).

## Step 3: Test the system

After uploading the file and creating the webhook:

1. Go to: `https://q-tech-store.com/notify.php?action=test`
2. You should see: `{"success":true,"sent":0,"failed":0}`
3. If you have tokens registered, check `tokens_registered` will be > 0

## How it works

1. **User opens app** → Token registered to server
2. **You add product in WooCommerce** → Webhook fires
3. **Server receives webhook** → Sends FCM push to all registered devices
4. **User gets notification** → Taps to open product

## Troubleshooting

### Check logs
Visit: `https://q-tech-store.com/notify.log`

### Check token count
Visit: `https://q-tech-store.com/notify.php?action=status`

### Test notification manually
```bash
curl -X POST "https://q-tech-store.com/notify.php?action=test" \
  -H "Content-Type: application/json" \
  -d '{"title":"Test","body":"Hello from QTech!"}'
```
