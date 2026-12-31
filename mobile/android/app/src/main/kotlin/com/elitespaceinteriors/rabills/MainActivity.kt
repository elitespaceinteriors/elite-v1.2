package com.elitespaceinteriors.rabills

import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.browser.customtabs.CustomTabsIntent
import com.elitespaceinteriors.rabills.ui.AppUi
import com.elitespaceinteriors.rabills.ui.EliteTheme

class MainActivity : ComponentActivity() {
    private val model: AppModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val clear = SystemBarStyle.light(android.graphics.Color.TRANSPARENT, android.graphics.Color.TRANSPARENT)
        enableEdgeToEdge(clear, clear)
        if (savedInstanceState == null) receive(intent)
        setContent { EliteTheme { AppUi(model, ::openSignIn) } }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        receive(intent)
    }

    override fun onStart() {
        super.onStart()
        if (model.signedIn.value) model.send()
    }

    private fun receive(intent: Intent?) {
        val reply = intent?.data?.takeIf { it.scheme == "eliterabills" } ?: return
        intent.data = null
        model.finishSignIn(reply)
    }

    private fun openSignIn() {
        try {
            CustomTabsIntent.Builder().setShowTitle(true).build().launchUrl(this, model.app.session.startSignIn())
        } catch (e: android.content.ActivityNotFoundException) {
            model.message = "Install or enable a web browser to sign in."
        }
    }
}
