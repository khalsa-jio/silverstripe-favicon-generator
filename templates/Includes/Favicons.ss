<%-- 
SilverStripe Favicon Generator Module
Complete favicon setup template include

Usage in your Page.ss template:
<% include Favicons %>

This template automatically includes all necessary favicon links and meta tags
based on the files configured in Site Settings > Favicon tab.
--%>

<% with $SiteConfig %>
    <%-- Standard favicon (ICO format for legacy browsers) --%>
    <% if $Favicon %>
        <link rel="icon" type="image/x-icon" href="$Favicon.Link">
    <% end_if %>
    
    <%-- PNG favicons for modern browsers --%>
    <% if $Favicon16x16 %>
        <link rel="icon" type="image/png" sizes="16x16" href="$Favicon16x16.Link">
    <% end_if %>
    
    <% if $Favicon32x32 %>
        <link rel="icon" type="image/png" sizes="32x32" href="$Favicon32x32.Link">
    <% end_if %>
    
    <%-- Apple Touch Icon for iOS devices --%>
    <% if $AppleTouchIcon %>
        <link rel="apple-touch-icon" sizes="180x180" href="$AppleTouchIcon.Link">
    <% end_if %>
    
    <%-- Safari Pinned Tab Icon --%>
    <% if $SafariPinnedTab %>
        <link rel="mask-icon" href="$SafariPinnedTab.Link" color="$getMaskIconColour">
    <% end_if %>
    
    <%-- Web App Manifest for PWA support --%>
    <% if $Manifest %>
        <link rel="manifest" href="$Manifest.Link">
    <% end_if %>
    
    <%-- Theme color for mobile browsers --%>
    <% if $FaviconManifestThemeColour %>
        <meta name="theme-color" content="$FaviconManifestThemeColour">
    <% end_if %>
    
    <%-- Microsoft application config for Windows tiles --%>
    <% if $BrowserConfig %>
        <meta name="msapplication-config" content="$BrowserConfig.Link">
    <% end_if %>
    
    <%-- MS Application tile color (fallback if browserconfig.xml not available) --%>
    <% if $FaviconMSAppTileColour %>
        <meta name="msapplication-TileColor" content="$FaviconMSAppTileColour">
    <% end_if %>
    
    <%-- MS Application tile image (fallback) --%>
    <% if $MSTile150x150 %>
        <meta name="msapplication-TileImage" content="$MSTile150x150.Link">
    <% end_if %>
<% end_with %>