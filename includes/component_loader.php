<?php




class ComponentLoader {
    private $componentsPath;
    
    public function __construct($basePath = null) {
        $this->componentsPath = $basePath ?? dirname(__DIR__) . '/components/';
    }
    
    


    public function loadSvg($filename) {
        $svgPath = $this->componentsPath . $filename . '.svg';
        if (file_exists($svgPath)) {
            return file_get_contents($svgPath);
        }
        
        return null;
    }
    
    


    public function getComponentPath($filename) {
        $svgPath = $this->componentsPath . $filename . '.svg';
        if (file_exists($svgPath)) {
            return 'components/' . $filename . '.svg';
        }
        $webpPath = $this->componentsPath . $filename . '.webp';
        if (file_exists($webpPath)) {
            return 'components/' . $filename . '.webp';
        }
        return null;
    }
    
    


    public function getThumbnailPath($filename) {
        return 'components/' . $filename;
    }
    
    


    public function componentExists($filename) {
        $svgPath = $this->componentsPath . $filename . '.svg';
        $webpPath = $this->componentsPath . $filename . '.webp';
        return file_exists($svgPath) || file_exists($webpPath);
    }
    
    


    public function loadScalableSvg($filename, $scale = 1.0) {
        $svgContent = $this->loadSvg($filename);
        if (!$svgContent) {
            return null;
        }
        
        
        preg_match('/viewBox=["\']([^"\']+)["\']/', $svgContent, $viewBoxMatch);
        preg_match('/width=["\']([^"\']+)["\']/', $svgContent, $widthMatch);
        preg_match('/height=["\']([^"\']+)["\']/', $svgContent, $heightMatch);
        
        $viewBox = $viewBoxMatch[1] ?? '0 0 100 100';
        
        
        return $svgContent;
    }
    
    


    public function getAvailableComponents() {
        $components = [];
        $svgFiles = glob($this->componentsPath . '*.svg');
        $webpFiles = glob($this->componentsPath . '*.webp');
        
        $processed = [];
        
        foreach ($svgFiles as $file) {
            $basename = pathinfo($file, PATHINFO_FILENAME);
            $pngExists = file_exists($this->componentsPath . $basename . '.png');
            $processed[$basename] = true;
            
            $components[] = [
                'id' => $basename,
                'svg_file' => $basename . '.svg',
                'png_file' => $pngExists ? $basename . '.png' : null,
                'has_thumbnail' => $pngExists,
                'type' => 'svg'
            ];
        }
        
        foreach ($webpFiles as $file) {
            $basename = pathinfo($file, PATHINFO_FILENAME);
            if (isset($processed[$basename])) continue; 
            $components[] = [
                'id' => $basename,
                'svg_file' => null,
                'webp_file' => $basename . '.webp',
                'png_file' => null,
                'has_thumbnail' => true,
                'type' => 'webp'
            ];
        }
        
        return $components;
    }
}
