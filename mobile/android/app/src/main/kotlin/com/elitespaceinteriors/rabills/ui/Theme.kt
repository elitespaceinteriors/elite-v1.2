package com.elitespaceinteriors.rabills.ui

import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.addPathNodes
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

// Tokens from docs/DESIGN_SYSTEM.md.
val Burgundy = Color(0xFF802E31)
val Tint = Color(0xFFF8EEEE)
val TintInk = Color(0xFF6D2326)
val CanvasStone = Color(0xFFF7F6F4)
val Subtle = Color(0xFFF4F1EE)
val Hairline = Color(0xFFE7E2DE)
val Ink = Color(0xFF252329)
val Muted = Color(0xFF6E6970)
val Success = Color(0xFF2E6F4E)
val SuccessTint = Color(0xFFE8F3EC)
val Warning = Color(0xFF9A5B13)
val WarningTint = Color(0xFFFBF1E2)

private val colors = lightColorScheme(
    primary = Burgundy, onPrimary = Color.White, primaryContainer = Tint, onPrimaryContainer = TintInk,
    secondary = Burgundy, onSecondary = Color.White, secondaryContainer = Tint, onSecondaryContainer = TintInk,
    background = CanvasStone, onBackground = Ink, surface = Color.White, onSurface = Ink, surfaceVariant = Subtle, onSurfaceVariant = Muted,
    surfaceContainerLowest = Color.White, surfaceContainerLow = Color.White, surfaceContainer = Color.White, surfaceContainerHigh = Color.White, surfaceContainerHighest = Subtle,
    inversePrimary = Color(0xFFFFD9DA), outline = Color(0xFF8B858C), outlineVariant = Hairline, error = Color(0xFFBA1A1A), onError = Color.White,
)

private val type = Typography().let {
    it.copy(
        headlineSmall = it.headlineSmall.copy(fontWeight = FontWeight.Bold, fontSize = 22.sp),
        titleLarge = it.titleLarge.copy(fontWeight = FontWeight.Bold, fontSize = 19.sp),
        titleMedium = it.titleMedium.copy(fontWeight = FontWeight.SemiBold),
    )
}

/** Figures line up in columns. */
val Figures = TextStyle(fontFeatureSettings = "tnum")

@Composable fun EliteTheme(content: @Composable () -> Unit) = MaterialTheme(
    colorScheme = colors, typography = type, content = content,
    shapes = Shapes(extraSmall = RoundedCornerShape(7.dp), small = RoundedCornerShape(10.dp), medium = RoundedCornerShape(12.dp), large = RoundedCornerShape(16.dp)),
)

object Icons {
    val Back = icon("M20,11H7.83l5.59,-5.59L12,4l-8,8 8,8 1.41,-1.41L7.83,13H20v-2z")
    val Next = icon("M10,6L8.59,7.41 13.17,12l-4.58,4.59L10,18l6,-6z")
    val Previous = icon("M15.41,7.41L14,6l-6,6 6,6 1.41,-1.41L10.83,12z")
    val Add = icon("M19,13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z")
    val Bill = icon("M18,17H6v-2h12v2zM18,13H6v-2h12v2zM18,9H6V7h12v2zM3,22l1.5,-1.5L6,22l1.5,-1.5L9,22l1.5,-1.5L12,22l1.5,-1.5L15,22l1.5,-1.5L18,22l1.5,-1.5L21,22V2l-1.5,1.5L18,2l-1.5,1.5L15,2l-1.5,1.5L12,2l-1.5,1.5L9,2 7.5,3.5 6,2 4.5,3.5 3,2v20z")
    val Person = icon("M12,12c2.21,0 4,-1.79 4,-4s-1.79,-4 -4,-4 -4,1.79 -4,4 1.79,4 4,4zM12,14c-2.67,0 -8,1.34 -8,4v2h16v-2c0,-2.66 -5.33,-4 -8,-4z")
    val Delete = icon("M6,19c0,1.1 0.9,2 2,2h8c1.1,0 2,-0.9 2,-2V7H6v12zM19,4h-3.5l-1,-1h-5l-1,1H5v2h14V4z")
    val Close = icon("M19,6.41L17.59,5 12,10.59 6.41,5 5,6.41 10.59,12 5,17.59 6.41,19 12,13.41 17.59,19 19,17.59 13.41,12z")
    val Backspace = icon("M22,3H7c-0.69,0 -1.23,0.35 -1.59,0.88L0,12l5.41,8.11c0.36,0.53 0.9,0.89 1.59,0.89h15c1.1,0 2,-0.9 2,-2V5c0,-1.1 -0.9,-2 -2,-2zM19,15.59L17.59,17 14,13.41 10.41,17 9,15.59 12.59,12 9,8.41 10.41,7 14,10.59 17.59,7 19,8.41 15.41,12 19,15.59z")

    val Microsoft = icon("M2 2h9.5v9.5H2zM12.5 2H22v9.5h-9.5zM2 12.5h9.5V22H2zM12.5 12.5H22V22h-9.5z")
    private fun icon(path: String) = ImageVector.Builder("", 24.dp, 24.dp, 24f, 24f).addPath(addPathNodes(path), fill = SolidColor(Color.Black)).build()
}
