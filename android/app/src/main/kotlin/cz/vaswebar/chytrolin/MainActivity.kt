package cz.vaswebar.chytrolin

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.admin.DevicePolicyManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.Typeface
import android.net.Uri
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.util.Log
import android.view.Gravity
import android.view.View
import android.view.WindowInsets
import android.view.WindowInsetsController
import android.view.WindowManager
import android.webkit.CookieManager
import android.webkit.PermissionRequest
import android.webkit.RenderProcessGoneDetail
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView
import android.window.OnBackInvokedDispatcher

/**
 * Jediná obrazovka aplikace: WebView přes celý displej v režimu kiosku.
 * Načítá jen vlastní doménu (BuildConfig.BASE_URL), ostatní adresy blokuje.
 */
class MainActivity : Activity() {

    private lateinit var root: FrameLayout
    private lateinit var connecting: View
    private var webView: WebView? = null
    private val handler = Handler(Looper.getMainLooper())
    private var retryDelayMs = RETRY_MIN_MS
    private var pageFailed = false
    lateinit var bridge: JsBridge
        private set

    private val baseUri: Uri by lazy { Uri.parse(BuildConfig.BASE_URL) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)

        Kiosk.configure(this)
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            // Bez device ownera se zeptáme klasicky (jednou při instalaci)
            requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), REQ_AUDIO)
        }

        bridge = JsBridge(this)
        root = FrameLayout(this)
        connecting = buildConnectingView()
        root.addView(connecting)
        setContentView(root)

        // Zpět nedělá nic – z aplikace se nedá omylem odejít
        if (android.os.Build.VERSION.SDK_INT >= 33) {
            onBackInvokedDispatcher.registerOnBackInvokedCallback(OnBackInvokedDispatcher.PRIORITY_DEFAULT) { }
        }

        createWebView()
        loadStart(intent)
        Updater.schedule(this)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        if (intent.getStringExtra(EXTRA_PAIR) != null) loadStart(intent)
    }

    /** Spárování: adb shell am start -n cz.vaswebar.chytrolin/.MainActivity --es pair TOKEN */
    private fun loadStart(intent: Intent?) {
        val pair = intent?.getStringExtra(EXTRA_PAIR)?.takeIf { it.matches(Regex("^[a-f0-9]{48}$")) }
        val url = if (pair != null) "${BuildConfig.BASE_URL}/?pair=$pair" else "${BuildConfig.BASE_URL}/"
        webView?.loadUrl(url)
    }

    @SuppressLint("SetJavaScriptEnabled", "JavascriptInterface")
    private fun createWebView() {
        webView?.let { root.removeView(it); it.destroy() }
        val wv = WebView(this)
        WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)
        with(wv.settings) {
            javaScriptEnabled = true
            domStorageEnabled = true
            mediaPlaybackRequiresUserGesture = false
            allowFileAccess = false
            allowContentAccess = false
            setSupportZoom(false)
            builtInZoomControls = false
            textZoom = 100 // velikost písma řídí web, ne systém (jinak by se rozpadlo rozvržení)
            cacheMode = WebSettings.LOAD_DEFAULT
            userAgentString = "$userAgentString ChytrolinApp/${BuildConfig.VERSION_NAME}"
        }
        CookieManager.getInstance().setAcceptCookie(true)
        wv.setBackgroundColor(Color.parseColor("#CFE6D7"))
        wv.isHapticFeedbackEnabled = false
        wv.setOnLongClickListener { true } // žádné kontextové menu
        wv.isLongClickable = false
        wv.addJavascriptInterface(bridge, "ChytrolinBridge")
        wv.webViewClient = KioskWebClient()
        wv.webChromeClient = KioskChromeClient()
        root.addView(wv, 0, FrameLayout.LayoutParams(-1, -1))
        webView = wv
    }

    fun isOwnUrl(url: Uri?): Boolean =
        url != null && url.scheme == baseUri.scheme && url.host == baseUri.host && url.port == baseUri.port

    fun currentPageIsOwn(): Boolean = isOwnUrl(webView?.url?.let(Uri::parse))

    fun evalJs(script: String) {
        handler.post { webView?.evaluateJavascript(script, null) }
    }

    private inner class KioskWebClient : WebViewClient() {
        override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
            // Vlastní web; v iframe ještě přehrávač videí (youtube-nocookie.com)
            val allowed = isOwnUrl(request.url) ||
                (!request.isForMainFrame && request.url.host == "www.youtube-nocookie.com")
            if (!allowed) Log.w(TAG, "Blokována adresa: ${request.url}")
            return !allowed
        }

        override fun onPageStarted(view: WebView, url: String?, favicon: android.graphics.Bitmap?) {
            pageFailed = false
        }

        override fun onPageFinished(view: WebView, url: String?) {
            if (!pageFailed) {
                connecting.visibility = View.GONE
                retryDelayMs = RETRY_MIN_MS
                CookieManager.getInstance().flush()
            }
        }

        override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
            if (!request.isForMainFrame) return
            Log.w(TAG, "Chyba načtení: ${error.errorCode} ${error.description}")
            pageFailed = true
            showConnectingAndRetry()
        }

        override fun onRenderProcessGone(view: WebView, detail: RenderProcessGoneDetail): Boolean {
            Log.e(TAG, "WebView spadl (crash=${detail.didCrash()}), vytvářím znovu")
            createWebView()
            loadStart(null)
            return true
        }
    }

    private inner class KioskChromeClient : WebChromeClient() {
        override fun onPermissionRequest(request: PermissionRequest) {
            // Mikrofon jen pro vlastní web, nic jiného
            val own = isOwnUrl(request.origin)
            val wantsAudio = request.resources.contains(PermissionRequest.RESOURCE_AUDIO_CAPTURE)
            runOnUiThread {
                if (own && wantsAudio) request.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE))
                else request.deny()
            }
        }
    }

    private fun showConnectingAndRetry() {
        connecting.visibility = View.VISIBLE
        handler.removeCallbacksAndMessages(RETRY_TOKEN)
        handler.postAtTime({ webView?.reload() }, RETRY_TOKEN, android.os.SystemClock.uptimeMillis() + retryDelayMs)
        retryDelayMs = (retryDelayMs * 2).coerceAtMost(RETRY_MAX_MS)
    }

    private fun buildConnectingView(): View {
        val title = TextView(this).apply {
            text = getString(R.string.connecting)
            textSize = 40f
            setTextColor(Color.parseColor("#1A1A18"))
            typeface = Typeface.create("sans-serif-medium", Typeface.NORMAL)
            gravity = Gravity.CENTER
        }
        val detail = TextView(this).apply {
            text = getString(R.string.connecting_detail)
            textSize = 24f
            setTextColor(Color.parseColor("#4A4740"))
            gravity = Gravity.CENTER
            setPadding(0, 24, 0, 0)
        }
        return LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setBackgroundColor(Color.parseColor("#F2F0EB"))
            addView(title)
            addView(detail)
            isClickable = true
            setOnClickListener { webView?.reload() }
        }
    }

    override fun onResume() {
        super.onResume()
        hideSystemUi()
        Kiosk.enterLockTask(this)
        webView?.onResume()
    }

    override fun onPause() {
        CookieManager.getInstance().flush()
        webView?.onPause()
        super.onPause()
    }

    override fun onWindowFocusChanged(hasFocus: Boolean) {
        super.onWindowFocusChanged(hasFocus)
        if (hasFocus) hideSystemUi()
    }

    private fun hideSystemUi() {
        window.insetsController?.let {
            it.hide(WindowInsets.Type.statusBars() or WindowInsets.Type.navigationBars())
            it.systemBarsBehavior = WindowInsetsController.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
        }
    }

    @Deprecated("Starší Android: zpět nedělá nic")
    @Suppress("DEPRECATION")
    override fun onBackPressed() { /* nic */ }

    override fun onDestroy() {
        bridge.shutdown()
        webView?.destroy()
        super.onDestroy()
    }

    /** Odchod z kiosku pro Jana (PIN ověřil server). Otevře systémová nastavení. */
    fun exitKiosk() {
        runOnUiThread {
            Kiosk.leaveLockTask(this)
            startActivity(Intent(android.provider.Settings.ACTION_SETTINGS).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        }
    }

    fun setScreenBrightness(value: Float) {
        runOnUiThread {
            window.attributes = window.attributes.apply {
                screenBrightness = if (value < 0f) WindowManager.LayoutParams.BRIGHTNESS_OVERRIDE_NONE else value.coerceIn(0.01f, 1f)
            }
        }
    }

    fun batteryStatus(): Pair<Int?, Boolean?> {
        val i = registerReceiver(null, IntentFilter(Intent.ACTION_BATTERY_CHANGED)) ?: return null to null
        val level = i.getIntExtra(android.os.BatteryManager.EXTRA_LEVEL, -1)
        val scale = i.getIntExtra(android.os.BatteryManager.EXTRA_SCALE, -1)
        val plugged = i.getIntExtra(android.os.BatteryManager.EXTRA_PLUGGED, 0)
        val pct = if (level >= 0 && scale > 0) level * 100 / scale else null
        return pct to (plugged != 0)
    }

    fun isDeviceOwner(): Boolean =
        (getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager).isDeviceOwnerApp(packageName)

    fun adminComponent() = ComponentName(this, KioskAdminReceiver::class.java)

    companion object {
        const val TAG = "Chytrolin"
        const val EXTRA_PAIR = "pair"
        private const val REQ_AUDIO = 1
        private const val RETRY_MIN_MS = 5_000L
        private const val RETRY_MAX_MS = 60_000L
        private val RETRY_TOKEN = Any()
    }
}
