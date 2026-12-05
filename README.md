![Crypto Payment Gateway with Instant Payouts](.wordpress-org/banner-1544x500.png)

# Crypto Payment Gateway with Instant Payouts

Accept Bitcoin, USDT, Ethereum and 100+ coins right on your store: QR code, exact amount, and payouts straight to your wallet.

- Guide and screenshots: https://cryptopayr.com/plugin/crypto-payment-gateway-with-instant-payouts
- Documentation: https://cryptopayr.com/docs-reseller#wordpress
- Download: https://cryptopayr.com/assets/downloads/crypto-payment-gateway-with-instant-payouts.zip

## Description
Crypto Payment Gateway with Instant Payouts lets your WooCommerce store accept crypto without sending customers anywhere else. After placing the order, the customer picks a coin and network and sees a QR code, the address and the exact amount to send, right on your store. The order updates by itself when the payment arrives.

**No account. No approval. No waiting.** Install the plugin, enter your email and the wallet you want to be paid to, and you can take payments the same minute. There is no sign-up form, no identity check and no application to wait on.

**Your money goes straight to your wallet.** Payments are paid out to the wallet you set, automatically, once they are confirmed. Very small amounts wait until they reach the minimum payout for your coin (usually a couple of dollars), then go out together. You don't log in anywhere to ask for a payout.

### What your customers get
* Bitcoin, USDT, USDC, Ethereum, Litecoin, Solana, TRON, BNB, Monero, TON and 100+ more coins, on every common network.
* A coin list, then a network list, so they pay on the network their wallet or exchange uses.
* A QR code, the address and the exact amount, with copy buttons.
* Live status: the page shows when the payment is seen and when it is confirmed, then takes them to their order.
* If they send too little, the page says how much is still missing.

### What you get
* Payments sent on to your own wallet automatically (USDC, Bitcoin, Ethereum, Litecoin, Solana and more), small amounts once they reach your coin's minimum payout.
* Our service fee: 7% per payment. You choose whether the customer pays it on top or you pay it.
* The payout to your wallet carries the network's transaction fee, taken from the amount sent.
* Orders marked paid by themselves as soon as the payment is confirmed.
* Part payments handled for you: the order notes say exactly what arrived, and an order paid short is put on hold for you to decide.
* Works with any store currency that has an exchange rate, from $5 to $10,000 per order (or the same in your currency).
* Works with the classic checkout and the block checkout, and with High-Performance Order Storage.
* No chargebacks on payments you receive.

### Want card payments too?
Use **Card and Crypto Payment Gateway with Instant Payouts** to offer cards and crypto in one payment method, or **Instant Approval Credit Card Payment Gateway for WooCommerce** for card payments only.

## Installation
1. Install and activate the plugin (WooCommerce must be active).
2. Go to **WooCommerce → Settings → Payments → Crypto Payment Gateway with Instant Payouts**.
3. Enter your email, choose the coin and network you want to be paid in, and paste your wallet address.
4. Tick **Enable** and save.
5. Place a small test order to see the whole payment from start to finish.

## Frequently Asked Questions
### Do I need an account?
No. Your email and a wallet address are all it takes. Your payments are kept under your email.

### When do I get paid?
Each payment is sent on to your wallet automatically once it is confirmed. Very small amounts wait until they reach the minimum payout for your coin (usually a couple of dollars), then go out together.

### What does it cost?
Our service fee is 7% of each payment. In the settings you choose whether the customer pays it on top of the order or it comes out of your payout.  The payout to your wallet carries the network's transaction fee, taken from the amount sent.

### Which wallet can I be paid to?
The settings list every coin and network that payouts can go to, for example USDC on Polygon, BNB Smart Chain or Ethereum, Bitcoin, Ethereum, Litecoin, Solana, TRON and Monero. Use a wallet you control and double-check the address: a payout to a wrong address can't be reversed.

### How are orders confirmed?
When a payment is made, the store is told about it and checks the payment for itself before marking the order paid. If that message never reaches your store (for example on a test site that isn't online), the store checks its open orders every few minutes, and again when the customer comes back from paying.

### What if a customer pays too little?
The order note shows how much arrived. If the payment window closes before the rest arrives, the order goes on hold so you can collect the rest or refund the customer. You can also choose to complete such orders automatically.

### How do refunds work?
The money is already in your wallet, so you refund the customer from your wallet directly.

### Is there a minimum or maximum order?
From $5 to $10,000 per order, or the same amount in your store's currency.

## External services
This plugin uses the CryptoPayr payments service (https://cryptopayr.com) to take payments and to send your money on to your wallet. It can't work without it.

What is sent, and when:

* **When a customer places an order** with this payment method, your store sends the payment service: the order number, the order total and currency, your email (to keep your payments together; never shown to customers), the wallet address and coin you set for payouts, who pays the service fee, and your store's addresses for the return page and payment notices.
* **While a payment is open**, your store asks the payment service for its status (when the payment notice arrives, when the customer comes back, and every few minutes for open orders of the last two days).
* **On the payment page**, the customer's browser loads the coins and networks, the deposit address and the payment status straight from cryptopayr.com. Only the payment number and the chosen coin and network are sent.
* **When you open this payment method's settings**, your store asks the payment service which coins and networks payouts can go to.

Nothing is sent before you open the settings or switch the payment method on. While it is switched off, the plugin contacts nobody.

The payment service sends your store a payment notice when a payment arrives. Each notice is signed, and your store checks the payment with the service before it changes an order.

CryptoPayr terms of service: https://cryptopayr.com/legal/terms
CryptoPayr privacy policy: https://cryptopayr.com/legal/privacy

## Screenshots
![Customers pick a coin and a network on your store.](.wordpress-org/screenshot-1.png)
*Customers pick a coin and a network on your store.*

![QR code, address and the exact amount to send.](.wordpress-org/screenshot-2.png)
*QR code, address and the exact amount to send.*

![Settings: your email, payout coin and wallet.](.wordpress-org/screenshot-3.png)
*Settings: your email, payout coin and wallet.*

![Order notes show every payment.](.wordpress-org/screenshot-4.png)
*Order notes show every payment.*

## Changelog
### 1.0.0
* First release.

## Upgrade Notice
### 1.0.0
First release.

## License

GPLv2 or later. See [LICENSE](LICENSE).
