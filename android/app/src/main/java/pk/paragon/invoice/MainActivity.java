package pk.paragon.invoice;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.Handler;
import android.os.Looper;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.core.content.FileProvider;
import androidx.core.splashscreen.SplashScreen;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** The app: a full-screen view of the quotation site with phone-native PDF and WhatsApp handling. */
public class MainActivity extends Activity {

    private static final int REQ_FILE = 1;
    private static final int REQ_STORAGE = 2;

    private WebView web;
    private SwipeRefreshLayout refresh;
    private ProgressBar progress;
    private View offline;
    private ValueCallback<Uri[]> fileCallback;
    private boolean firstLoadDone = false;
    private Runnable pendingDownload;

    private final ExecutorService io = Executors.newSingleThreadExecutor();
    private final Handler main = new Handler(Looper.getMainLooper());
    private String siteHost;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        SplashScreen splash = SplashScreen.installSplashScreen(this);
        super.onCreate(savedInstanceState);
        splash.setKeepOnScreenCondition(() -> !firstLoadDone);
        main.postDelayed(() -> firstLoadDone = true, 4000); // never keep the splash longer than this

        siteHost = Uri.parse(BuildConfig.SITE_URL).getHost();
        buildLayout();
        setupWebView();

        if (savedInstanceState != null) {
            web.restoreState(savedInstanceState);
        } else {
            web.loadUrl(startUrl(getIntent()));
        }
    }

    private String startUrl(Intent intent) {
        Uri data = intent != null ? intent.getData() : null;
        if (data != null && siteHost.equals(data.getHost())) return data.toString();
        return BuildConfig.SITE_URL;
    }

    private int dp(int v) {
        return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics());
    }

    private void buildLayout() {
        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.parseColor("#F4F6F9"));

        web = new WebView(this);
        refresh = new SwipeRefreshLayout(this);
        refresh.addView(web, new ViewGroup.LayoutParams(-1, -1));
        refresh.setColorSchemeColors(Color.parseColor("#0F4C81"));
        refresh.setOnRefreshListener(() -> web.reload());
        // Only pull-to-refresh at the top of a page, and never on the form (it would lose what was typed).
        refresh.setOnChildScrollUpCallback((parent, child) -> web.getScrollY() > 0 || isFormPage());
        root.addView(refresh, new FrameLayout.LayoutParams(-1, -1));

        progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setIndeterminate(false);
        progress.setMax(100);
        progress.setProgressTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#F5A623")));
        progress.setProgressBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.TRANSPARENT));
        FrameLayout.LayoutParams plp = new FrameLayout.LayoutParams(-1, dp(3));
        plp.gravity = Gravity.TOP;
        root.addView(progress, plp);
        progress.setVisibility(View.GONE);

        offline = buildOfflineView();
        offline.setVisibility(View.GONE);
        root.addView(offline, new FrameLayout.LayoutParams(-1, -1));

        setContentView(root);
    }

    private View buildOfflineView() {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setGravity(Gravity.CENTER);
        box.setPadding(dp(32), dp(32), dp(32), dp(32));
        box.setBackgroundColor(Color.parseColor("#F4F6F9"));
        box.setClickable(true);

        TextView icon = new TextView(this);
        icon.setText("\u26A0");
        icon.setTextSize(48);
        icon.setGravity(Gravity.CENTER);
        icon.setTextColor(Color.parseColor("#0F4C81"));
        box.addView(icon);

        TextView title = new TextView(this);
        title.setText("No internet connection");
        title.setTextSize(20);
        title.setTextColor(Color.parseColor("#1B2430"));
        title.setGravity(Gravity.CENTER);
        title.setPadding(0, dp(12), 0, dp(6));
        box.addView(title);

        TextView body = new TextView(this);
        body.setText("Check your mobile data or Wi-Fi, then try again.");
        body.setTextSize(15);
        body.setTextColor(Color.parseColor("#5B6573"));
        body.setGravity(Gravity.CENTER);
        box.addView(body);

        Button retry = new Button(this);
        retry.setText("Try again");
        retry.setTextColor(Color.WHITE);
        retry.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#0F4C81")));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-2, -2);
        lp.topMargin = dp(20);
        box.addView(retry, lp);
        retry.setOnClickListener(v -> {
            offline.setVisibility(View.GONE);
            String u = web.getUrl();
            if (u == null || u.startsWith("about:") || u.startsWith("data:")) web.loadUrl(BuildConfig.SITE_URL);
            else web.reload();
        });
        return box;
    }

    private boolean isFormPage() {
        String u = web.getUrl();
        if (u == null) return false;
        String p = Uri.parse(u).getPath();
        return p != null && (p.endsWith("/edit.php") || p.endsWith("/letterheads.php") || p.endsWith("/services.php") || p.endsWith("/settings.php") || p.endsWith("/customers.php") && u.contains("id="));
    }

    @SuppressLint({"SetJavaScriptEnabled", "JavascriptInterface"})
    private void setupWebView() {
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setSupportZoom(false);
        s.setBuiltInZoomControls(false);
        s.setDisplayZoomControls(false);
        s.setSupportMultipleWindows(false);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setMediaPlaybackRequiresUserGesture(true);
        s.setUserAgentString(s.getUserAgentString() + " QuotationsApp/" + BuildConfig.VERSION_NAME);
        web.setOverScrollMode(View.OVER_SCROLL_NEVER);

        CookieManager cm = CookieManager.getInstance();
        cm.setAcceptCookie(true);
        cm.setAcceptThirdPartyCookies(web, false);

        web.addJavascriptInterface(new Bridge(), "QuotationsApp");

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                return handleUrl(request.getUrl());
            }

            @Override
            public void onPageStarted(WebView view, String url, android.graphics.Bitmap favicon) {
                progress.setVisibility(View.VISIBLE);
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                progress.setVisibility(View.GONE);
                refresh.setRefreshing(false);
                firstLoadDone = true;
                CookieManager.getInstance().flush();
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    refresh.setRefreshing(false);
                    progress.setVisibility(View.GONE);
                    firstLoadDone = true;
                    offline.setVisibility(View.VISIBLE);
                }
            }
        });

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView view, int newProgress) {
                progress.setProgress(newProgress);
            }

            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (fileCallback != null) fileCallback.onReceiveValue(null);
                fileCallback = callback;
                try {
                    startActivityForResult(params.createIntent(), REQ_FILE);
                } catch (ActivityNotFoundException e) {
                    fileCallback = null;
                    toast("No app found to pick a file");
                    return false;
                }
                return true;
            }
        });

        web.setDownloadListener((url, userAgent, contentDisposition, mimeType, length) ->
                saveToDownloads(url, URLUtil.guessFileName(url, contentDisposition, mimeType), mimeType));
    }

    /** true = the app handled it; false = load it in the app's page. */
    private boolean handleUrl(Uri uri) {
        String scheme = uri.getScheme() == null ? "" : uri.getScheme();
        if ((scheme.equals("http") || scheme.equals("https")) && siteHost.equals(uri.getHost())) {
            String path = uri.getPath() == null ? "" : uri.getPath();
            if (path.endsWith("/pdf.php")) {
                boolean download = uri.getQueryParameter("download") != null;
                String id = uri.getQueryParameter("id");
                String name = "Quotation-" + (id == null ? "document" : id) + ".pdf";
                if (download) saveToDownloads(uri.toString(), name, "application/pdf");
                else fetchPdf(uri.toString(), name, file -> openPdf(file));
                return true;
            }
            return false;
        }
        // WhatsApp, phone calls, email and other websites open in their own apps.
        try {
            Intent i = new Intent(Intent.ACTION_VIEW, uri);
            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            startActivity(i);
        } catch (ActivityNotFoundException e) {
            toast("No app found to open this");
        }
        return true;
    }

    // ---------------- PDF handling ----------------

    interface FileReady { void run(File f); }

    private String cookieUa() {
        return web.getSettings().getUserAgentString();
    }

    /** Downloads a file with the app's login cookie into the app's private cache, then runs ready on the main thread. */
    private void fetchPdf(String url, String fallbackName, FileReady ready) {
        progress.setVisibility(View.VISIBLE);
        progress.setProgress(30);
        final String cookies = CookieManager.getInstance().getCookie(url);
        final String ua = cookieUa();
        io.execute(() -> {
            HttpURLConnection c = null;
            try {
                c = (HttpURLConnection) new URL(url).openConnection();
                if (cookies != null) c.setRequestProperty("Cookie", cookies);
                c.setRequestProperty("User-Agent", ua);
                c.setConnectTimeout(20000);
                c.setReadTimeout(60000);
                int code = c.getResponseCode();
                if (code != 200) throw new Exception("HTTP " + code);
                String cd = c.getHeaderField("Content-Disposition");
                String name = cd != null ? URLUtil.guessFileName(url, cd, c.getContentType()) : fallbackName;
                if (name == null || name.isEmpty() || name.startsWith("pdf.php")) name = fallbackName;
                File dir = new File(getCacheDir(), "pdfs");
                dir.mkdirs();
                File[] old = dir.listFiles();
                if (old != null) for (File f : old) f.delete();
                File out = new File(dir, safeName(name));
                try (InputStream in = c.getInputStream(); OutputStream os = new FileOutputStream(out)) {
                    byte[] buf = new byte[16384];
                    int n;
                    while ((n = in.read(buf)) > 0) os.write(buf, 0, n);
                }
                main.post(() -> { progress.setVisibility(View.GONE); ready.run(out); });
            } catch (Exception e) {
                main.post(() -> { progress.setVisibility(View.GONE); toast("Could not get the PDF. Check your internet and try again."); });
            } finally {
                if (c != null) c.disconnect();
            }
        });
    }

    private static String safeName(String n) {
        return n.replaceAll("[\\\\/:*?\"<>|]", "_");
    }

    private Uri contentUri(File f) {
        return FileProvider.getUriForFile(this, getPackageName() + ".files", f);
    }

    private void openPdf(File f) {
        Intent i = new Intent(Intent.ACTION_VIEW);
        i.setDataAndType(contentUri(f), "application/pdf");
        i.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        try {
            startActivity(i);
        } catch (ActivityNotFoundException e) {
            toast("No PDF viewer found. Use Download instead.");
        }
    }

    private void sharePdf(File f, String text) {
        Intent send = new Intent(Intent.ACTION_SEND);
        send.setType("application/pdf");
        send.putExtra(Intent.EXTRA_STREAM, contentUri(f));
        if (text != null && !text.isEmpty()) send.putExtra(Intent.EXTRA_TEXT, text);
        send.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        Intent chooser = Intent.createChooser(send, "Send PDF");
        chooser.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        startActivity(chooser);
    }

    /** Saves a file from the site (with the login cookie) into the phone's Downloads folder. */
    private void saveToDownloads(String url, String name, String mime) {
        if (Build.VERSION.SDK_INT < 29 && checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            pendingDownload = () -> saveToDownloads(url, name, mime);
            requestPermissions(new String[]{Manifest.permission.WRITE_EXTERNAL_STORAGE}, REQ_STORAGE);
            return;
        }
        fetchPdf(url, name != null ? name : "document.pdf", f -> io.execute(() -> {
            try {
                copyToDownloads(f, mime != null ? mime : "application/pdf");
                main.post(() -> toast("Saved to Downloads: " + f.getName()));
            } catch (Exception e) {
                main.post(() -> toast("Could not save the file"));
            }
        }));
    }

    private void copyToDownloads(File f, String mime) throws Exception {
        OutputStream os;
        if (Build.VERSION.SDK_INT >= 29) {
            android.content.ContentValues v = new android.content.ContentValues();
            v.put(android.provider.MediaStore.MediaColumns.DISPLAY_NAME, f.getName());
            v.put(android.provider.MediaStore.MediaColumns.MIME_TYPE, mime);
            v.put(android.provider.MediaStore.MediaColumns.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
            Uri uri = getContentResolver().insert(android.provider.MediaStore.Downloads.EXTERNAL_CONTENT_URI, v);
            if (uri == null) throw new Exception("insert failed");
            os = getContentResolver().openOutputStream(uri);
        } else {
            File dir = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
            dir.mkdirs();
            os = new FileOutputStream(new File(dir, f.getName()));
        }
        try (InputStream in = new java.io.FileInputStream(f); OutputStream out = os) {
            byte[] buf = new byte[16384];
            int n;
            while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
        }
    }

    private void toast(String msg) {
        Toast.makeText(this, msg, Toast.LENGTH_SHORT).show();
    }

    /** Called from the page's JavaScript (assets/app.js) as window.QuotationsApp. */
    class Bridge {
        @JavascriptInterface
        public void sharePdf(String url, String fileName, String text) {
            main.post(() -> fetchPdf(url, fileName, f -> MainActivity.this.sharePdf(f, text)));
        }

        @JavascriptInterface
        public void openPdf(String url, String fileName) {
            main.post(() -> fetchPdf(url, fileName, f -> MainActivity.this.openPdf(f)));
        }
    }

    // ---------------- Activity plumbing ----------------

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        if (requestCode == REQ_FILE && fileCallback != null) {
            fileCallback.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(resultCode, data));
            fileCallback = null;
            return;
        }
        super.onActivityResult(requestCode, resultCode, data);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] results) {
        if (requestCode == REQ_STORAGE) {
            Runnable r = pendingDownload;
            pendingDownload = null;
            if (results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED && r != null) r.run();
            else toast("Storage permission is needed to save to Downloads");
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        Uri data = intent.getData();
        if (data != null && siteHost.equals(data.getHost())) web.loadUrl(data.toString());
    }

    @SuppressWarnings("deprecation")
    @Override
    public void onBackPressed() {
        if (offline.getVisibility() == View.VISIBLE && web.canGoBack()) {
            offline.setVisibility(View.GONE);
            web.goBack();
        } else if (web.canGoBack()) {
            web.goBack();
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        web.saveState(outState);
    }

    @Override
    protected void onPause() {
        super.onPause();
        web.onPause();
        CookieManager.getInstance().flush();
    }

    @Override
    protected void onResume() {
        super.onResume();
        web.onResume();
    }

    @Override
    protected void onDestroy() {
        io.shutdownNow();
        web.destroy();
        super.onDestroy();
    }
}
