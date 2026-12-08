<?php
/**
 * Platform profiles: the editorial content of each review page (/reviews/<platform>-reviews) and the facts on
 * the platform data page (/prediction-markets/<slug>). Stored in table platform_profiles (JSON per platform),
 * edited in Admin → Platforms → Review content, and published to app/cache/profiles.json — the public pages
 * read only that file.
 */
if (!defined('SPH_APP')) { http_response_code(404); exit; }

const PROFILES_FILE = __DIR__ . '/cache/profiles.json';

/** Default content (seeded once; admins edit it afterwards). Facts checked December 2026 — platforms change often. */
function profiles_seed_data(): array
{
    return [
        'kalshi' => [
            'tagline' => 'Best for US-regulated event trading',
            'score' => 8.7,
            'scores' => ['Legal & safety' => 9.5, 'Fees & pricing' => 8.0, 'Markets & liquidity' => 9.2, 'Deposits & payouts' => 8.6, 'App & experience' => 8.4],
            'coverage' => 'Politics · Sports · Economy · Crypto · Culture',
            'access' => 'CFTC regulated',
            'verdict_title' => 'A strong choice for US-regulated access',
            'verdict' => 'Kalshi is the most established federally regulated prediction market in the US. It has deep liquidity on sports, politics and economic data, easy USD funding and fast card withdrawals. Fees are small but not zero, so check the fee on each trade — especially on contracts priced near 50¢.',
            'overview' => "Kalshi is a US exchange where you trade yes/no event contracts — \"Will the Fed cut rates in March?\", \"Who wins the Super Bowl?\". Each contract pays \$1 if the event happens and \$0 if it does not, so the price (1¢–99¢) works like the market's probability.\n\nKalshi was founded in 2018 and in 2020 became the first exchange approved by the CFTC to list event contracts. Since then it has grown into one of the two largest prediction markets in the world, with thousands of markets across sports, elections, economics, weather, crypto and culture.",
            'facts' => [
                ['Regulation', 'CFTC-regulated exchange (designated contract market)'],
                ['Available in', 'United States (most states) and many other countries'],
                ['Founded', '2018 · New York, USA'],
                ['Markets', 'Sports, politics, economics, weather, crypto, culture'],
                ['Trading fees', 'Taker fee ≈ 7% × price × (1 − price), max about 2¢ per contract; lower maker fee'],
                ['Minimum deposit', '$10 (wire $1,000)'],
                ['Deposit methods', 'Bank transfer (ACH), debit card, PayPal, Venmo, wire, crypto'],
                ['Withdrawal time', 'Debit card: hours · bank: 1–3 business days · crypto: ~30 min'],
                ['Verification', 'ID check (KYC) required before trading'],
                ['Apps', 'iOS, Android and web'],
            ],
            'pros' => ['Federally regulated by the CFTC', 'Huge choice of markets, from Fed rates to the NFL', 'Deep liquidity on popular markets', 'Easy USD deposits incl. PayPal and Venmo', 'Fast debit-card withdrawals'],
            'cons' => ['Trading fees on every taker order', 'Up to 2% fee on card deposits', 'Some states restrict sports contracts', 'Many small markets have thin order books'],
            'sections' => [
                ['How Kalshi works', "You buy Yes or No shares at the current price. If you buy Yes at 35¢ and the event happens, each share pays \$1 — a 65¢ profit. You can also sell before the market closes to lock in a gain or cut a loss.\n\nKalshi is an exchange, not a sportsbook: you trade against other users through an order book, and Kalshi earns a small fee per trade instead of setting odds against you."],
                ['Fees', "Kalshi charges a taker fee when your order fills immediately: roughly 7% × price × (1 − price) per contract, rounded up to the next cent. That is about 2¢ per contract at a 50¢ price and less near 1¢ or 99¢. Resting (maker) orders pay a much smaller fee. Bank, PayPal and Venmo deposits are free; debit-card deposits can cost up to 2%."],
                ['Markets', "Sports are the biggest category (NFL, NBA, MLB, NHL, college sports, soccer, tennis, golf), followed by politics and elections, economic data (CPI, jobs, Fed decisions), company and financial markets, weather, crypto prices and culture (awards, music, TV)."],
                ['Deposits & withdrawals', "Fund your account with ACH bank transfer, debit card, PayPal, Venmo, wire or crypto. Withdrawals to a debit card usually arrive within hours, bank transfers in one to three business days and crypto in about 30 minutes. Bank deposits can be held for a couple of days before they can be withdrawn."],
                ['Safety & regulation', "Kalshi is regulated by the US Commodity Futures Trading Commission. Customer money is held in segregated accounts and every account goes through identity verification. Some states have challenged sports contracts in court, so availability of sports markets can change by state."],
            ],
            'faq' => [
                ['Is Kalshi legal in the US?', 'Yes. Kalshi is a CFTC-regulated exchange. Some states have challenged its sports contracts, so check the app for what is available where you live.'],
                ['How much does Kalshi charge?', 'A small fee per contract on taker orders — up to about 2¢ at a 50¢ price — and a lower fee on maker orders. Most deposit methods are free; card deposits can cost up to 2%.'],
                ['How fast are Kalshi withdrawals?', 'Debit-card withdrawals usually arrive within hours; bank transfers take one to three business days.'],
                ['Can I use Kalshi outside the US?', 'Kalshi accepts users from many countries, funded by debit card, crypto or wire. Check kalshi.com for your country.'],
            ],
        ],
        'polymarket' => [
            'tagline' => 'Best for market variety and global liquidity',
            'score' => 8.3,
            'scores' => ['Legal & safety' => 7.6, 'Fees & pricing' => 8.8, 'Markets & liquidity' => 9.5, 'Deposits & payouts' => 8.0, 'App & experience' => 8.5],
            'coverage' => 'Politics · Crypto · Sports · World events',
            'access' => 'Global + US app',
            'verdict_title' => 'The biggest market list in the world',
            'verdict' => 'Polymarket has the widest choice of markets and some of the deepest liquidity anywhere, from elections to geopolitics and crypto. The international site runs on crypto (USDC) and blocks many countries; US users now have a separate CFTC-regulated Polymarket US app with a smaller market list.',
            'overview' => "Polymarket is the largest crypto-based prediction market. Prices for every outcome trade between 1¢ and 99¢ and settle at \$1 for the right answer, so the price reads as a live probability that news outlets now quote daily.\n\nThe international platform runs on the Polygon blockchain with USDC. After leaving the US market in 2022, Polymarket returned in 2025–2026 with Polymarket US, a separate app operated through a CFTC-licensed exchange that it acquired, starting with sports and expanding from there.",
            'facts' => [
                ['Regulation', 'International: offshore, crypto-based · Polymarket US: CFTC-regulated exchange'],
                ['Available in', 'Most countries (international site) · US via the Polymarket US app'],
                ['Founded', '2020 · New York, USA'],
                ['Markets', 'Politics, world events, crypto, sports, economics, culture, tech'],
                ['Trading fees', 'Many markets have no trading fee; some categories charge a small taker fee'],
                ['Minimum deposit', 'No fixed minimum (network fees apply)'],
                ['Deposit methods', 'USDC and other crypto, card via partners (international) · bank/card in the US app'],
                ['Withdrawal time', 'Crypto: minutes · US app: by payment method'],
                ['Verification', 'Wallet sign-up internationally · ID check in the US app'],
                ['Apps', 'Web, iOS and Android'],
            ],
            'pros' => ['The largest choice of markets anywhere', 'Deep liquidity on major events', 'Many markets are fee-free', 'Fast crypto deposits and withdrawals', 'Separate regulated US app'],
            'cons' => ['International site blocks or limits many countries', 'Crypto wallet and USDC needed outside the US', 'US app has fewer markets than the global site', 'Sorting through thousands of niche markets takes time'],
            'sections' => [
                ['How Polymarket works', "Every market has outcomes (Yes/No or several candidates). You buy shares of the outcome you think will happen; correct shares pay \$1 when the market resolves. Prices move with supply and demand, and you can sell any time before resolution.\n\nTrades match on an order book between users. Markets resolve using public sources defined in each market's rules."],
                ['Fees', "Polymarket has historically charged no trading fee on most markets and earns from selected fee-bearing categories. Check the order ticket before you trade — it shows any fee. Crypto network and bridge fees can apply when you move money in or out."],
                ['Markets', "Polymarket is known for politics and world events (elections worldwide, geopolitics, central banks), crypto prices, tech and AI, culture and a growing sports offering. New markets appear every day."],
                ['Deposits & withdrawals', "On the international site you fund your account with USDC (or swap other crypto) and withdraw back to a crypto wallet, usually within minutes. The US app accepts regular US payment methods."],
                ['Safety & regulation', "Polymarket International is not licensed in most countries and blocks or limits access in many of them, including the UK, France, Germany, Australia and others. Polymarket US is a separate, CFTC-regulated venue for US residents. Always check that the platform is allowed where you live."],
            ],
            'faq' => [
                ['Is Polymarket legal in the US?', 'US residents can use Polymarket US, a separate CFTC-regulated app. The international site is not for US users.'],
                ['Does Polymarket charge fees?', 'Most markets have no trading fee; some categories charge a small taker fee shown on the order ticket. Crypto network fees can apply.'],
                ['Do I need crypto?', 'On the international site, yes — accounts are funded in USDC. The US app uses regular payment methods.'],
                ['Which countries are blocked?', 'Sanctioned regions are fully blocked and many countries (e.g. UK, France, Germany, Australia, Singapore) are limited. Check Polymarket’s geoblocking page.'],
            ],
        ],
        'robinhood' => [
            'tagline' => 'Best for Robinhood users',
            'score' => 8.2,
            'scores' => ['Legal & safety' => 9.0, 'Fees & pricing' => 8.4, 'Markets & liquidity' => 7.8, 'Deposits & payouts' => 8.4, 'App & experience' => 9.0],
            'coverage' => 'Sports · Politics · Economy · Culture',
            'access' => 'US',
            'verdict_title' => 'Easiest start if you already use Robinhood',
            'verdict' => 'Robinhood puts prediction markets inside the same app you use for stocks and crypto. Fees are low and capped, the app is the most polished in the category, and contracts are cleared through CFTC-registered partners. The market list is smaller than Kalshi or Polymarket.',
            'overview' => "Robinhood added a Prediction Markets hub to its app in 2025. You trade yes/no event contracts on sports, the economy, politics and culture from the same account and balance you already use for investing.\n\nThe contracts are listed on CFTC-regulated exchanges and cleared by Robinhood Derivatives as a clearing member of partners such as Kalshi and ForecastEx.",
            'facts' => [
                ['Regulation', 'CFTC-regulated contracts via Robinhood Derivatives'],
                ['Available in', 'Most US states (some contracts limited by state)'],
                ['Launched', '2025'],
                ['Markets', 'Sports, economics (Fed, jobs), politics, culture'],
                ['Trading fees', 'Up to 1¢ Robinhood commission + up to 1¢ exchange fee per contract'],
                ['Minimum deposit', 'No minimum stated'],
                ['Deposit methods', 'Bank transfer, instant bank transfer, debit card, Robinhood balance'],
                ['Withdrawal time', 'Instant to debit (1.75% fee) or free ACH in a few days'],
                ['Verification', 'Robinhood account with ID check, 18+ (21+ in some states)'],
                ['Apps', 'Robinhood app (iOS, Android), web for research'],
            ],
            'pros' => ['Inside the Robinhood app you already use', 'Low, capped fees (max 2¢ per contract)', 'Very polished mobile experience', 'Uses the same balance as investing'],
            'cons' => ['Fewer markets than Kalshi or Polymarket', 'Instant withdrawals cost 1.75%', 'Not available in Maryland; sports limited in some states', 'US only'],
            'sections' => [
                ['How it works', "Open the Prediction Markets hub in the Robinhood app, pick a market and buy Yes or No contracts priced between 1¢ and 99¢. A correct contract pays \$1. You can sell before the event to take profit or limit losses."],
                ['Fees', "Robinhood charges a commission of up to 1¢ per contract (lower with Robinhood Gold), plus an exchange fee of up to 1¢. The maximum is 2¢ per contract, opening or closing."],
                ['Markets', "Sports (game outcomes, combos and some player contracts), economic events such as Fed rate decisions and jobs reports, major political events and culture markets like award shows."],
                ['Deposits & withdrawals', "Deposits come from your linked bank, debit card or Robinhood balance. Standard ACH withdrawals are free; instant withdrawals to a debit card or bank cost 1.75%."],
                ['Safety & regulation', "Contracts trade on CFTC-regulated exchanges and are cleared through Robinhood Derivatives. Availability depends on your state — Maryland does not allow event contracts and some states limit sports contracts."],
            ],
            'faq' => [
                ['Is Robinhood prediction markets legal?', 'Yes, the contracts are CFTC-regulated. Some states limit event or sports contracts.'],
                ['What are the fees?', 'Up to 2¢ per contract in total (Robinhood commission + exchange fee).'],
                ['Do I need a separate account?', 'No. You use your normal Robinhood account and balance.'],
            ],
        ],
        'predictit' => [
            'tagline' => 'Best for US politics',
            'score' => 7.8,
            'scores' => ['Legal & safety' => 8.5, 'Fees & pricing' => 6.2, 'Markets & liquidity' => 7.6, 'Deposits & payouts' => 7.0, 'App & experience' => 7.5],
            'coverage' => 'Politics',
            'access' => 'US political markets',
            'verdict_title' => 'The politics specialist — watch the fees',
            'verdict' => 'PredictIt is the original US political market, with detailed contracts on elections, Congress and appointments. Its higher position limit and new regulatory status make it more useful than before, but the 10% profit fee and 5% withdrawal fee make it one of the most expensive platforms.',
            'overview' => "PredictIt started in 2014 as a research project with Victoria University of Wellington and became the best-known place to trade US political outcomes. Markets cover elections at every level, Congress, the Supreme Court, cabinet picks and some world politics.\n\nIn 2025 PredictIt reached an agreement with the CFTC and moved toward full exchange status, lifting the old \$850 per-contract limit and the cap on traders per market.",
            'facts' => [
                ['Regulation', 'CFTC-regulated (exchange and clearing approval in 2025)'],
                ['Available in', 'United States'],
                ['Founded', '2014'],
                ['Markets', 'US and world politics'],
                ['Trading fees', '10% of profits on each winning position'],
                ['Withdrawal fee', '5% of the amount withdrawn'],
                ['Position limit', '$3,500 per contract'],
                ['Deposit methods', 'Bank transfer (ACH), debit and credit card'],
                ['Withdrawal time', 'Up to 5 business days (ACH or check)'],
                ['Apps', 'Mobile web (no native app)'],
            ],
            'pros' => ['The deepest US political market list', 'Simple, focused interface', 'Higher $3,500 limit per contract', 'Regulated in the US'],
            'cons' => ['10% fee on profits', '5% fee on every withdrawal', 'Politics only — no sports or crypto', 'No native mobile app'],
            'sections' => [
                ['How PredictIt works', "Each market lists contracts (e.g. one per candidate). Shares trade between 1¢ and 99¢ and pay \$1 if correct. Prices react quickly to polls, debates and news."],
                ['Fees', "PredictIt takes 10% of the profit on each winning position and 5% of every withdrawal. On small edges the fees can cancel out your profit, so factor them in before trading."],
                ['Markets', "US presidential, Senate, House and governor races, party control, primaries, Supreme Court and cabinet questions, plus selected international elections."],
                ['Deposits & withdrawals', "Deposit by bank transfer or card. Withdrawals go out by ACH or check and can take up to five business days, minus the 5% withdrawal fee."],
                ['Safety & regulation', "PredictIt operated for years under a CFTC no-action letter and in 2025 obtained approval to run as a regulated exchange and clearing house. Identity verification is required."],
            ],
            'faq' => [
                ['How much can I invest on PredictIt?', 'Up to $3,500 per contract.'],
                ['What fees does PredictIt charge?', '10% of profits on winning trades and 5% on withdrawals.'],
                ['Does PredictIt have sports markets?', 'No, PredictIt focuses on politics.'],
            ],
        ],
        'crypto-com' => [
            'tagline' => 'Best for crypto users',
            'score' => 7.9,
            'scores' => ['Legal & safety' => 8.6, 'Fees & pricing' => 7.8, 'Markets & liquidity' => 7.6, 'Deposits & payouts' => 8.4, 'App & experience' => 8.2],
            'coverage' => 'Crypto · Sports · Finance · Politics',
            'access' => 'Selected US states',
            'verdict_title' => 'Prediction markets inside a big crypto app',
            'verdict' => 'Crypto.com offers event contracts through its own CFTC-regulated exchange, inside the main Crypto.com app. It shines for short-term crypto price markets and sports parlays, and it supports many funding options including crypto. It is not available in New York or Arizona, and sports are limited in several states.',
            'overview' => "Crypto.com lists event contracts through Crypto.com | Derivatives North America (CDNA), a CFTC-regulated exchange and clearing house. The Predict tab in the Crypto.com app covers sports, crypto price windows, economics, politics and culture.\n\nCrypto.com also supplies markets to other brands, so many sports prediction products in the US run on its exchange.",
            'facts' => [
                ['Regulation', 'CFTC-regulated via Crypto.com Derivatives North America'],
                ['Available in', 'Most US states (not NY or AZ; no sports in some states)'],
                ['Markets', 'Crypto price windows, sports & parlays, economics, politics, culture'],
                ['Trading fees', 'Small per-contract exchange fee (about 2¢ per $1 contract)'],
                ['Deposit methods', 'ACH, wire, card, PayPal, Google Pay, crypto'],
                ['Withdrawal time', 'Crypto: ~2 hours · ACH: 1–3 days'],
                ['Verification', 'ID check, 18+ (or state age of majority)'],
                ['Apps', 'Crypto.com app (Predict tab), iOS and Android'],
            ],
            'pros' => ['Own CFTC-regulated exchange', 'Short crypto markets (minutes to weekly)', 'Sports parlays up to six legs', 'Many deposit options, including crypto'],
            'cons' => ['Not available in New York or Arizona', 'Sports limited in several states', 'Fee structure differs by contract size', 'App is busy if you only want predictions'],
            'sections' => [
                ['How it works', "Open the Predict tab, pick an event and buy Yes or No. Contracts settle at a fixed amount if correct. You can close early at the current price."],
                ['Fees', "Crypto.com charges a small exchange fee per contract (for \$1 contracts about 2¢ to open or close early); larger contracts can add a technology fee. Fees are shown before you confirm."],
                ['Markets', "Crypto price ranges over 5 minutes to a week, major US sports with parlays, economic releases, politics, climate and culture."],
                ['Deposits & withdrawals', "Fund with bank transfer, card, PayPal, Google Pay or crypto. Crypto withdrawals usually take about two hours; bank withdrawals one to three days."],
                ['Safety & regulation', "CDNA is registered with the CFTC as an exchange and clearing house. Access is blocked in New York and Arizona, and sports contracts are unavailable in states such as Illinois, Maryland, Michigan, Nevada, New Jersey and Ohio."],
            ],
            'faq' => [
                ['Is Crypto.com prediction trading legal?', 'Yes, through its CFTC-regulated exchange, in most US states.'],
                ['Which states are excluded?', 'New York and Arizona; several other states have no sports contracts.'],
                ['Can I deposit with crypto?', 'Yes, along with bank, card, PayPal and Google Pay.'],
            ],
        ],
        'draftkings' => [
            'tagline' => 'Best for sports audiences',
            'score' => 7.4,
            'scores' => ['Legal & safety' => 8.2, 'Fees & pricing' => 7.6, 'Markets & liquidity' => 6.8, 'Deposits & payouts' => 8.0, 'App & experience' => 8.2],
            'coverage' => 'Sports · Finance · Crypto · Politics',
            'access' => 'Limited rollout',
            'verdict_title' => 'A familiar brand, still building depth',
            'verdict' => 'DraftKings Predictions brings event contracts to one of the biggest names in US sports. The app is easy to use, the fee is a simple 2¢ per contract and the $5 minimum is low. Market depth is still behind the leaders, and sports availability depends on your state.',
            'overview' => "DraftKings launched its standalone Predictions app in December 2025 under CFTC oversight. DraftKings acts as a broker; trades are executed and cleared by regulated partners.\n\nThe app focuses on sports but also lists financial, crypto, political and entertainment markets, and is aimed at states where online sports betting is not legal.",
            'facts' => [
                ['Regulation', 'CFTC-regulated (DraftKings as introducing broker)'],
                ['Available in', 'About 38 US states + DC (not ME, NH)'],
                ['Launched', 'December 2025'],
                ['Markets', 'Sports, finance, crypto (daily BTC/ETH), politics, entertainment'],
                ['Trading fees', '2¢ per contract bought or sold'],
                ['Minimum deposit', '$5'],
                ['Deposit methods', 'Debit card, Apple Pay, ACH, wire'],
                ['Withdrawal time', 'Card/Apple Pay: up to 2 days · bank: 2–7 business days'],
                ['Apps', 'iOS, Android, desktop'],
            ],
            'pros' => ['Trusted US sports brand', 'Simple 2¢ fee', '$5 minimum deposit', 'Free deposits and withdrawals'],
            'cons' => ['Thinner markets than Kalshi or Polymarket', 'Sports not available in every state', 'Separate app from the sportsbook'],
            'sections' => [
                ['How it works', "Pick a game or event, choose Yes or No and buy contracts. Winning contracts pay out at settlement; you can sell early at the market price."],
                ['Fees', "DraftKings charges 2¢ per contract when you buy or sell. Deposits and withdrawals are free."],
                ['Markets', "NFL, NBA, MLB, NHL, college sports and more, plus daily crypto price markets, economic and financial events, politics and entertainment."],
                ['Deposits & withdrawals', "Deposit from \$5 by debit card, Apple Pay, ACH or wire. Withdrawals take up to two business days by card and two to seven by bank transfer."],
                ['Safety & regulation', "DraftKings operates as a CFTC-registered introducing broker; execution, clearing and custody are handled by regulated third parties."],
            ],
            'faq' => [
                ['Is DraftKings Predictions the same as the sportsbook?', 'No. It is a separate app with event contracts under federal (CFTC) rules.'],
                ['What does it cost?', '2¢ per contract bought or sold; no deposit or withdrawal fees.'],
            ],
        ],
        'fanduel' => [
            'tagline' => 'Sports-led prediction markets',
            'score' => 8.0,
            'scores' => ['Legal & safety' => 8.8, 'Fees & pricing' => 7.6, 'Markets & liquidity' => 7.6, 'Deposits & payouts' => 8.2, 'App & experience' => 8.6],
            'coverage' => 'Sports · Finance · Economic events',
            'access' => 'Selected US states',
            'verdict_title' => 'Backed by CME Group, built for sports fans',
            'verdict' => 'FanDuel Predicts is a joint venture with CME Group, the world’s largest derivatives exchange. It mixes sports contracts (in states without legal sports betting) with finance, commodity and economic markets. The app is highly rated, but fees are higher than the cheapest exchanges.',
            'overview' => "FanDuel and CME Group launched FanDuel Predicts in December 2025. Accounts are held with FanDuel Prediction Markets LLC, a registered futures commission merchant, and contracts trade on CFTC-regulated exchanges.\n\nBesides sports, you can trade on the S&P 500, Nasdaq-100, oil, gold, crypto and economic data like CPI and GDP.",
            'facts' => [
                ['Regulation', 'CFTC-regulated; FanDuel Prediction Markets LLC is an FCM'],
                ['Available in', 'Nearly all US states; sports only in states without legal online sports betting'],
                ['Launched', 'December 2025 (with CME Group)'],
                ['Markets', 'Sports, stock indices, commodities, crypto, economic data, culture'],
                ['Trading fees', 'About 2% of potential payout (≈2¢ per contract)'],
                ['Minimum deposit', '$5'],
                ['Deposit methods', 'Debit card, Apple Pay, online banking'],
                ['Withdrawal time', 'Card/Apple Pay: within 24h of approval · bank: up to 5 days'],
                ['Apps', 'iOS and Android'],
            ],
            'pros' => ['Partnered with CME Group', 'Finance and commodity markets, not just sports', 'Highly rated app', '$5 minimum deposit'],
            'cons' => ['Sports only in some states', 'Fee around 2% of payout', 'No credit cards', 'Mobile only'],
            'sections' => [
                ['How it works', "Choose an event, pick a side and buy contracts. Winning contracts pay out after settlement; you can cash out early at the current price."],
                ['Fees', "FanDuel Predicts charges a transaction fee of about 2% of the potential payout, shown at checkout. Early cash-outs can also carry a fee."],
                ['Markets', "Sports where allowed, plus S&P 500 and Nasdaq-100 levels, oil, gas and gold prices, crypto and economic releases."],
                ['Deposits & withdrawals', "Deposit from \$5 by debit card, Apple Pay or online banking. Card withdrawals arrive within 24 hours of approval; bank withdrawals take up to five business days."],
                ['Safety & regulation', "Accounts are with a CFTC-registered futures commission merchant and NFA member. Contracts trade on CFTC-regulated exchanges such as CME Group."],
            ],
            'faq' => [
                ['Is FanDuel Predicts the same as FanDuel Sportsbook?', 'No. It is a separate app and wallet under CFTC rules.'],
                ['Where are sports contracts available?', 'In states without legal online sports betting; finance markets are available almost everywhere.'],
            ],
        ],
        'prophetx' => [
            'tagline' => 'Sports exchange with low commission',
            'score' => 7.8,
            'scores' => ['Legal & safety' => 8.2, 'Fees & pricing' => 8.6, 'Markets & liquidity' => 7.2, 'Deposits & payouts' => 7.4, 'App & experience' => 7.6],
            'coverage' => 'Sports',
            'access' => 'US',
            'verdict_title' => 'A peer-to-peer sports exchange, now regulated',
            'verdict' => 'ProphetX turned its sports exchange into a CFTC-regulated prediction market in 2026. You trade sports outcomes against other users and only pay a 2% commission on net winnings — parlays are commission-free. Liquidity is good on major games but thinner elsewhere.',
            'overview' => "ProphetX grew out of Prophet Exchange, a New Jersey betting exchange launched in 2022, which later ran as a sweepstakes platform. In June 2026 it received designated contract market and clearing approval from the CFTC and relaunched nationwide as a sports prediction market.",
            'facts' => [
                ['Regulation', 'CFTC-regulated exchange and clearing house (2026)'],
                ['Available in', '49 US states (not Nevada)'],
                ['Markets', 'NFL, NBA, MLB, NHL, college sports, soccer — moneylines, spreads, totals, props, futures'],
                ['Trading fees', '2% of net winnings on straight trades · 0% on parlays'],
                ['Minimum deposit', '$10'],
                ['Apps', 'iOS, Android and web'],
            ],
            'pros' => ['Only pay commission when you win', 'Parlays are commission-free', 'Spreads, totals and player props', 'Regulated nationwide'],
            'cons' => ['Sports only', 'Smaller liquidity on niche games', 'Some states challenge sports contracts'],
            'sections' => [
                ['How it works', "Pick a game and a side; your order matches with another user taking the opposite view. If you win, you collect the payout minus commission."],
                ['Fees', "ProphetX charges 2% on net winnings for straight trades and nothing on parlays. There is no fee when you lose."],
                ['Markets', "Moneylines, spreads, totals, player props and futures across the major US leagues, college sports and soccer."],
                ['Safety & regulation', "ProphetX became a CFTC designated contract market and clearing organisation in 2026. Availability can change where states object to sports contracts."],
            ],
            'faq' => [
                ['How does ProphetX make money?', 'A 2% commission on net winnings (0% on parlays).'],
                ['Is ProphetX available in my state?', 'It is available in 49 states; Nevada is excluded.'],
            ],
        ],
        'novig' => [
            'tagline' => 'Commission-free sports exchange',
            'score' => 7.7,
            'scores' => ['Legal & safety' => 8.0, 'Fees & pricing' => 9.2, 'Markets & liquidity' => 6.8, 'Deposits & payouts' => 7.4, 'App & experience' => 7.6],
            'coverage' => 'Sports',
            'access' => 'US',
            'verdict_title' => 'Sharp prices with no commission (for now)',
            'verdict' => 'Novig relaunched in 2026 as a CFTC-regulated, sports-only prediction market and currently charges no commission. Player props and parlays are a highlight. It is new as a regulated exchange, so liquidity is still building and users must be 21+.',
            'overview' => "Novig started as a betting exchange in New Jersey and Colorado, moved to a sweepstakes model, and in 2026 had its Ludlow Exchange designated as a contract market by the CFTC. It launched nationwide in August 2026.",
            'facts' => [
                ['Regulation', 'CFTC designated contract market (Ludlow Exchange, 2026)'],
                ['Available in', 'Nationwide (aims for all 50 states)'],
                ['Launched', 'August 2026 as a regulated exchange'],
                ['Markets', 'Sports only — player props, parlays, multi-leg markets'],
                ['Trading fees', 'Commission-free at launch'],
                ['Age', '21+'],
            ],
            'pros' => ['No commission at launch', 'Player props and parlays', 'Regulated nationwide'],
            'cons' => ['Sports only', 'New exchange, liquidity still growing', '21+ only', 'Fees may be introduced later'],
            'sections' => [
                ['How it works', "Trade sports outcomes against other users at exchange prices instead of sportsbook odds. Winning positions pay out after the game settles."],
                ['Fees', "Novig launched without commission. The company has said fees could come later, so check the app before trading."],
                ['Safety & regulation', "Novig’s exchange is a CFTC designated contract market. Its earlier sweepstakes product has been shut down."],
            ],
            'faq' => [
                ['Does Novig charge fees?', 'Not at launch — trades are commission-free for now.'],
                ['What can I trade on Novig?', 'Sports only: games, player props and parlays.'],
            ],
        ],
        'limitless' => [
            'tagline' => 'On-chain crypto price markets',
            'score' => 7.5,
            'scores' => ['Legal & safety' => 6.4, 'Fees & pricing' => 7.8, 'Markets & liquidity' => 7.2, 'Deposits & payouts' => 8.4, 'App & experience' => 7.8],
            'coverage' => 'Crypto · Politics · Events',
            'access' => 'On-chain (not US)',
            'verdict_title' => 'Fast crypto markets on Base',
            'verdict' => 'Limitless runs short-term crypto price markets (minutes to a day) and event markets on the Base blockchain, funded with USDC. Sign-up is quick with a wallet or social login. It is not available to US residents, and its volume has dropped sharply in 2026.',
            'overview' => "Limitless is an on-chain prediction market on Base, the Ethereum network built by Coinbase. Shares trade from 1¢ to 99¢ and pay \$1 if correct. Bitcoin and Ether have 5-minute to daily up/down markets; other coins have hourly and daily markets.\n\nThe team raised a seed round backed by Coinbase Ventures and others and launched the LMTS token in 2025.",
            'facts' => [
                ['Regulation', 'Offshore, on-chain (US arm applied to the CFTC in 2026)'],
                ['Available in', 'Most countries — not the US or sanctioned regions'],
                ['Blockchain', 'Base (USDC)'],
                ['Markets', 'Crypto price up/down (5 min to daily), events'],
                ['Trading fees', 'Taker 5% × (1 − price) of trade value · makers free · AMM markets 0.4%'],
                ['Deposit methods', 'USDC on Base (or bridged)'],
                ['Withdrawal time', 'Minutes (on-chain transfer)'],
                ['Verification', 'Wallet or social login; ID can be requested'],
                ['Apps', 'Web app (installable on phone)'],
            ],
            'pros' => ['Very short crypto markets', 'Quick sign-up, no ID to start', 'Low-cost Base network', 'Makers pay no fee'],
            'cons' => ['Not available in the US', 'Crypto (USDC) only', 'Volume has fallen sharply', 'No native mobile app'],
            'sections' => [
                ['How it works', "Connect a wallet or sign in with a social account, deposit USDC on Base and buy Up/Down or Yes/No shares. Most markets use an order book; some newer ones use AMM pools."],
                ['Fees', "On newer markets takers pay 5% × (1 − price) of the trade value and makers pay nothing. AMM markets charge a flat 0.4%."],
                ['Safety & regulation', "Limitless is operated offshore and is not licensed in the US; US residents and sanctioned regions are blocked. Smart-contract and crypto risks apply."],
            ],
            'faq' => [
                ['Can I use Limitless in the US?', 'No, US residents are not allowed.'],
                ['What do I need to start?', 'A crypto wallet or social login and USDC on the Base network.'],
            ],
        ],
    ];
}

/** Published profiles [slug => profile] (no DB). */
function profiles_all(): array
{
    static $all = null;
    if ($all === null) {
        $d = is_file(PROFILES_FILE) ? json_decode((string)file_get_contents(PROFILES_FILE), true) : null;
        $all = is_array($d) ? $d : profiles_seed_data();
    }
    return $all;
}

function profile_get(string $slug): ?array
{
    return profiles_all()[$slug] ?? null;
}

/** Write app/cache/profiles.json from the database. */
function profiles_publish(): void
{
    $out = [];
    foreach (q('SELECT slug, data FROM platform_profiles ORDER BY slug')->fetchAll() as $r) {
        $d = json_decode((string)$r['data'], true);
        if (is_array($d)) $out[$r['slug']] = $d;
    }
    $tmp = PROFILES_FILE . '.tmp';
    if (file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false) rename($tmp, PROFILES_FILE);
}

/** Seed the default content once (setting profiles_v1). */
function profiles_seed(): array
{
    if (q("SELECT v FROM cms_settings WHERE k = 'profiles_v1'")->fetchColumn() === '1') {
        if (!is_file(PROFILES_FILE)) profiles_publish();
        return [];
    }
    foreach (profiles_seed_data() as $slug => $d) {
        q('INSERT IGNORE INTO platform_profiles (slug, data, updated_at) VALUES (?, ?, NOW())', [$slug, json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    }
    // the old /platform list now lives at /reviews
    q("INSERT IGNORE INTO cms_redirects (from_path, to_url, code) VALUES ('/platform', '/reviews', 301)");
    q("UPDATE cms_redirects SET to_url = '/reviews/kalshi-reviews' WHERE from_path = '/02-platform-review-kalshi'");
    q("INSERT INTO cms_settings (k, v) VALUES ('profiles_v1', '1') ON DUPLICATE KEY UPDATE v = '1'");
    profiles_publish();
    if (function_exists('cms_publish_cache')) cms_publish_cache();
    return ['Review content added for ' . count(profiles_seed_data()) . ' platforms; /platform now redirects to /reviews'];
}
