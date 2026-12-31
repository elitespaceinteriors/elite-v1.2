package com.elitespaceinteriors.rabills.ui

import android.content.Intent
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.scale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextLayoutResult
import androidx.compose.ui.text.TextMeasurer
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import com.elitespaceinteriors.rabills.*
import java.io.File

private const val PDF = "application/pdf"
private const val EXCEL = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"

@Composable fun PreparedScreen(model: AppModel, id: Long, back: () -> Unit) {
    val context = LocalContext.current
    val version by model.changes.collectAsState()
    val bill = remember(version) { model.bill(id) } ?: return Bar("Prepared bill", "", back)
    val waiting = remember(version) { model.pending(id).isNotEmpty() }
    var tab by rememberSaveable { mutableIntStateOf(0) }
    var attempt by remember { mutableIntStateOf(0) }
    var sheet by remember { mutableStateOf<Sheet?>(null) }
    var problem by remember { mutableStateOf<String?>(null) }
    var zoom by rememberSaveable { mutableFloatStateOf(1f) }
    var choosing by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var saving by remember { mutableStateOf<File?>(null) }
    LaunchedEffect(tab, attempt, bill.lockVersion) {
        sheet = null; problem = null
        try { sheet = model.sheet(id, bill.sheets[tab]) } catch (e: kotlinx.coroutines.CancellationException) { throw e }
        catch (e: Offline) { problem = "The prepared bill needs a connection." } catch (e: Exception) { problem = e.message }
    }
    val saver = { type: String -> ActivityResultContracts.CreateDocument(type) }
    val copy = { target: android.net.Uri? ->
        if (target != null) model.message = runCatching { context.contentResolver.openOutputStream(target)!!.use { out -> saving!!.inputStream().use { it.copyTo(out) } } }.fold({ "Saved to your phone." }, { "The file could not be saved." })
        saving = null
    }
    val savePdf = rememberLauncherForActivityResult(remember { saver(PDF) }, copy)
    val saveExcel = rememberLauncherForActivityResult(remember { saver(EXCEL) }, copy)
    fun share(file: File, type: String) {
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.files", file)
        context.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).setType(type).putExtra(Intent.EXTRA_STREAM, uri).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION), "Share bill"))
    }
    fun get(format: String, then: (File) -> Unit) { choosing = false; busy = true; model.download(bill, format, { busy = false }, then) }

    Scaffold(containerColor = CanvasStone, contentWindowInsets = WindowInsets(0),
        topBar = {
            Column {
                Bar("Prepared bill", "${bill.raNumber} · ${bill.client}", back)
                PrimaryScrollableTabRow(tab, containerColor = CanvasStone, edgePadding = 12.dp) { bill.sheets.forEachIndexed { i, name -> Tab(i == tab, { tab = i }, text = { Text(name) }) } }
            }
        },
        bottomBar = {
            Surface(color = Color.White, shadowElevation = 8.dp) {
                Row(Modifier.navigationBarsPadding().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    QuietButton("−", Modifier.width(52.dp).semantics { contentDescription = "Zoom out" }) { zoom = (zoom / 1.25f).coerceAtLeast(.4f) }
                    QuietButton("+", Modifier.width(52.dp).semantics { contentDescription = "Zoom in" }) { zoom = (zoom * 1.25f).coerceAtMost(3f) }
                    if (bill.can.download) BigButton(if (busy) "Preparing file…" else "Share or save", Modifier.weight(1f), !busy) { choosing = true }
                }
            }
        }) { padding ->
        Column(Modifier.padding(padding).fillMaxSize()) {
            if (waiting) Notice("Unsent measurements are not in this bill yet.", Modifier.padding(12.dp))
            val shown = sheet
            if (problem != null) Empty(Icons.Bill, "The sheet could not be shown", problem!!, "Try again") { attempt++ }
            else if (shown == null) Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator() }
            else SheetView(shown, zoom)
        }
    }
    if (choosing) AlertDialog({ choosing = false }, title = { Text("Share or save") }, text = {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            QuietButton("Share PDF", Modifier.fillMaxWidth()) { get("pdf") { share(it, PDF) } }
            QuietButton("Share Excel", Modifier.fillMaxWidth()) { get("xlsx") { share(it, EXCEL) } }
            QuietButton("Save PDF to phone", Modifier.fillMaxWidth()) { get("pdf") { saving = it; savePdf.launch(it.name) } }
            QuietButton("Save Excel to phone", Modifier.fillMaxWidth()) { get("xlsx") { saving = it; saveExcel.launch(it.name) } }
        }
    }, confirmButton = { TextButton({ choosing = false }) { Text("Cancel") } })
}

private class Cell(val x: Float, val row: Int, val width: Float, val rows: Int, val text: TextLayoutResult?, val style: String)
private class Laid(val cells: List<Cell>, val tops: FloatArray, val width: Float)

/** Lays the sheet out once at printed size, in the server's column widths. */
private fun lay(sheet: Sheet, measurer: TextMeasurer): Laid {
    val width = if (sheet.portrait) 860f else 1440f
    val total = sheet.widths.sum()
    val x = FloatArray(sheet.widths.size + 1).also { for (i in sheet.widths.indices) it[i + 1] = it[i] + (sheet.widths[i] / total * width).toFloat() }
    val spans = sheet.merges.associate { (r, c, rr, cc) -> (r to c) to (rr - r + 1 to cc - c + 1) }
    val covered = sheet.merges.flatMap { (r, c, rr, cc) -> (r..rr).flatMap { y -> (c..cc).map { y to it } } - (r to c) }.toSet()
    val heights = FloatArray(sheet.rows.size) { 8f }
    val cells = buildList {
        sheet.rows.forEachIndexed { r, row -> row.forEachIndexed { c, (value, style) ->
            if (r to c in covered) return@forEachIndexed
            val (down, across) = spans[r to c] ?: (1 to 1)
            val w = x[minOf(c + across, x.lastIndex)] - x[c]
            val text = if (value.isEmpty()) null else measurer.measure(value, TextStyle(color = Color.Black, fontSize = if (style == "title") 16.sp else 11.sp,
                fontWeight = if (style in setOf("head", "bold", "numb", "title")) FontWeight.Bold else null,
                textAlign = when (style) { "head", "center", "title" -> TextAlign.Center; "num", "numb" -> TextAlign.End; else -> TextAlign.Start }),
                constraints = (w - 8f).toInt().coerceAtLeast(1).let { Constraints(minWidth = it, maxWidth = it) }, density = Density(1f, 1f))
            if (down == 1 && text != null) heights[r] = maxOf(heights[r], text.size.height + 8f)
            add(Cell(x[c], r, w, down, text, style))
        } }
    }
    return Laid(cells, FloatArray(heights.size + 1).also { for (i in heights.indices) it[i + 1] = it[i] + heights[i] }, width)
}

@Composable private fun SheetView(sheet: Sheet, zoom: Float) {
    val measurer = rememberTextMeasurer(0)
    val laid = remember(sheet) { lay(sheet, measurer) }
    val down = rememberScrollState(); val across = rememberScrollState()
    val spoken = remember(sheet) { sheet.rows.joinToString(". ") { row -> row.map { it[0] }.filter { it.isNotBlank() }.joinToString(", ") }.take(4000) }
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val view = constraints.maxHeight
        Box(Modifier.fillMaxSize().verticalScroll(down).horizontalScroll(across).padding(12.dp).background(Color.White)) {
            Canvas(Modifier.size((laid.width * zoom).dp, (laid.tops.last() * zoom).dp).semantics { contentDescription = spoken }) {
                val s = zoom * density
                val from = down.value / s - 50; val to = (down.value + view) / s + 50
                scale(s, s, Offset.Zero) {
                    laid.cells.forEach { cell ->
                        val top = laid.tops[cell.row]; val bottom = laid.tops[minOf(cell.row + cell.rows, laid.tops.lastIndex)]
                        if (bottom < from || top > to) return@forEach
                        if (cell.style != "gap") drawRect(Color(0xFF333333), Offset(cell.x, top), Size(cell.width, bottom - top), style = Stroke(.6f))
                        cell.text?.let { drawText(it, topLeft = Offset(cell.x + 4, top + (bottom - top - it.size.height) / 2)) }
                    }
                }
            }
        }
    }
}
