package com.elitespaceinteriors.rabills.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.elitespaceinteriors.rabills.AppModel

@Composable fun AppUi(model: AppModel, openSignIn: () -> Unit) {
    val signedIn by model.signedIn.collectAsState()
    val snackbar = remember { SnackbarHostState() }
    LaunchedEffect(model.message) {
        model.message?.let { snackbar.showSnackbar(it, withDismissAction = true, duration = SnackbarDuration.Long); model.message = null }
    }
    if (signedIn) Main(model, snackbar) else SignIn(model, snackbar, openSignIn)
}

@Composable private fun Main(model: AppModel, snackbar: SnackbarHostState) {
    val nav = rememberNavController()
    val route = nav.currentBackStackEntryAsState().value?.destination?.route
    val tabs = buildList {
        add(Triple("bills", "Bills", Icons.Bill))
        if (model.app.session.mayCreate) add(Triple("new", "New bill", Icons.Add))
        add(Triple("account", "Account", Icons.Person))
    }
    val numbers = { vararg: String -> listOf(navArgument(vararg) { type = NavType.LongType }) }
    Scaffold(
        containerColor = CanvasStone, contentWindowInsets = WindowInsets(0),
        snackbarHost = { SnackbarHost(snackbar, Modifier.navigationBarsPadding()) },
        bottomBar = {
            if (route in tabs.map { it.first }) NavigationBar(containerColor = Color.White) {
                tabs.forEach { (to, label, icon) ->
                    NavigationBarItem(selected = route == to, label = { Text(label) }, icon = { Icon(icon, null) }, onClick = {
                        nav.navigate(to) { popUpTo(nav.graph.findStartDestination().id) { saveState = true }; launchSingleTop = true; restoreState = true }
                    })
                }
            }
        },
    ) { padding ->
        NavHost(nav, "bills", Modifier.padding(padding).consumeWindowInsets(padding)) {
            composable("bills") { BillsScreen(model) { nav.navigate("bill/$it") } }
            composable("new") { NewBillScreen(model) { id -> nav.navigate("bill/$id") { popUpTo("bills") } } }
            composable("account") { AccountScreen(model) { nav.navigate("bill/$it") } }
            composable("bill/{bill}", numbers("bill")) { entry ->
                val id = entry.arguments!!.getLong("bill")
                BillScreen(model, id, back = nav::popBackStack, openItem = { nav.navigate("bill/$id/item/$it") }, openPrepared = { nav.navigate("bill/$id/prepared") })
            }
            composable("bill/{bill}/item/{item}", numbers("bill") + numbers("item")) { entry ->
                val id = entry.arguments!!.getLong("bill")
                ItemScreen(model, id, entry.arguments!!.getLong("item"), back = nav::popBackStack) { item ->
                    nav.navigate("bill/$id/item/$item") { popUpTo("bill/{bill}") }
                }
            }
            composable("bill/{bill}/prepared", numbers("bill")) { PreparedScreen(model, it.arguments!!.getLong("bill"), nav::popBackStack) }
        }
    }
}

@Composable private fun SignIn(model: AppModel, snackbar: SnackbarHostState, open: () -> Unit) {
    Scaffold(containerColor = CanvasStone, snackbarHost = { SnackbarHost(snackbar, Modifier.navigationBarsPadding()) }) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).padding(24.dp), verticalArrangement = Arrangement.Center) {
            Icon(Icons.Bill, null, Modifier.size(48.dp), tint = Burgundy)
            Spacer(Modifier.height(24.dp))
            Text("Elite RA Bills", style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.Bold, modifier = Modifier.semantics { heading() })
            Text("Measure on site, check the claim and submit your running bills.", color = Muted, modifier = Modifier.padding(top = 8.dp, bottom = 32.dp))
            BigButton(if (model.signingIn) "Signing in…" else "Continue with Microsoft", enabled = !model.signingIn, icon = Icons.Microsoft, onClick = open)
            Text("Sign in with your organization account. Workspace access requires administrator approval.", color = Muted, style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(top = 12.dp))
        }
    }
}

// --- shared pieces -------------------------------------------------------------

@Composable fun BigButton(text: String, modifier: Modifier = Modifier, enabled: Boolean = true, icon: ImageVector? = null, onClick: () -> Unit) =
    Button(onClick, modifier.fillMaxWidth().heightIn(min = 52.dp), enabled, MaterialTheme.shapes.small) {
        if (icon != null) Icon(icon, null, Modifier.padding(end = 10.dp).size(20.dp))
        Text(text, style = MaterialTheme.typography.titleMedium, textAlign = TextAlign.Center)
    }

@Composable fun QuietButton(text: String, modifier: Modifier = Modifier, enabled: Boolean = true, onClick: () -> Unit) =
    OutlinedButton(onClick, modifier.heightIn(min = 52.dp), enabled, MaterialTheme.shapes.small, ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.primary), contentPadding = PaddingValues(horizontal = 12.dp)) { Text(text, textAlign = TextAlign.Center) }

@Composable fun Panel(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) =
    Surface(modifier.fillMaxWidth(), MaterialTheme.shapes.large, Color.White, border = androidx.compose.foundation.BorderStroke(1.dp, Hairline)) {
        Column(Modifier.padding(16.dp), content = content)
    }

@Composable fun Badge(text: String, ink: Color, tint: Color) =
    Text(text, Modifier.background(tint, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 4.dp), color = ink, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)

@Composable fun StatusBadge(status: String) = when (status) {
    "draft" -> Badge("Draft", TintInk, Tint)
    "submitted" -> Badge("Submitted", Success, SuccessTint)
    else -> Badge(status.replaceFirstChar(Char::uppercase), Muted, Subtle)
}

@Composable fun Notice(text: String, modifier: Modifier = Modifier, action: String? = null, onAction: () -> Unit = {}) =
    Row(modifier.fillMaxWidth().background(WarningTint, MaterialTheme.shapes.medium).padding(start = 14.dp, end = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(text, Modifier.weight(1f).padding(vertical = 12.dp), color = Warning, style = MaterialTheme.typography.bodyMedium)
        if (action != null) TextButton(onAction, Modifier.heightIn(min = 48.dp)) { Text(action) }
    }

@Composable fun Figure(label: String, value: String, modifier: Modifier = Modifier, strong: Boolean = false) = Column(modifier) {
    Text(label, color = Muted, style = MaterialTheme.typography.bodySmall)
    Text(value, style = (if (strong) MaterialTheme.typography.titleLarge else MaterialTheme.typography.titleMedium).merge(Figures))
}

@Composable fun Empty(icon: ImageVector, title: String, text: String, action: String? = null, onAction: () -> Unit = {}) =
    Column(Modifier.fillMaxWidth().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Icon(icon, null, Modifier.size(40.dp), tint = Muted)
        Text(title, Modifier.padding(top = 16.dp), style = MaterialTheme.typography.titleMedium, textAlign = TextAlign.Center)
        Text(text, Modifier.padding(top = 4.dp), color = Muted, textAlign = TextAlign.Center)
        if (action != null) TextButton(onAction, Modifier.heightIn(min = 48.dp)) { Text(action) }
    }

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun Bar(title: String, subtitle: String, back: () -> Unit) = TopAppBar(
    colors = TopAppBarDefaults.topAppBarColors(containerColor = CanvasStone),
    navigationIcon = { IconButton(back, Modifier.size(48.dp)) { Icon(Icons.Back, "Back") } },
    title = {
        Column {
            Text(title, Modifier.semantics { heading() }, style = MaterialTheme.typography.titleLarge, maxLines = 1, overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis)
            if (subtitle.isNotBlank()) Text(subtitle, color = Muted, style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis)
        }
    },
)
