<?php
// FPDF v1.86 - Version avec dimensions corrigées pour Adobe Reader
class FPDF {
    protected $page;
    protected $n;
    protected $offsets;
    protected $buffer;
    protected $pages;
    protected $state;
    protected $compress;
    protected $k;
    protected $DefOrientation;
    protected $CurOrientation;
    protected $StdPageSizes;
    protected $DefPageSize;
    protected $CurPageSize;
    protected $CurRotation;
    protected $PageInfo;
    protected $wPt, $hPt;
    protected $w, $h;
    protected $lMargin;
    protected $tMargin;
    protected $rMargin;
    protected $bMargin;
    protected $cMargin;
    protected $x, $y;
    protected $lasth;
    protected $LineWidth;
    protected $fontpath;
    protected $CoreFonts;
    protected $fonts;
    protected $FontFiles;
    protected $encodings;
    protected $cmaps;
    protected $FontFamily;
    protected $FontStyle;
    protected $underline;
    protected $CurrentFont;
    protected $FontSizePt;
    protected $FontSize;
    protected $DrawColor;
    protected $FillColor;
    protected $TextColor;
    protected $ColorFlag;
    protected $WithAlpha;
    protected $ws;
    protected $images;
    protected $PageLinks;
    protected $links;
    protected $AutoPageBreak;
    protected $PageBreakTrigger;
    protected $InHeader;
    protected $InFooter;
    protected $AliasNbPages;
    protected $ZoomMode;
    protected $LayoutMode;
    protected $PDFVersion;

    function __construct($orientation='P', $unit='mm', $size='A4') {
        // Initialisation de l'état
        $this->state = 0;
        $this->page = 0;
        $this->n = 2;
        $this->buffer = '';
        $this->pages = array();
        $this->PageInfo = array();
        $this->fonts = array();
        $this->FontFiles = array();
        $this->encodings = array();
        $this->cmaps = array();
        $this->images = array();
        $this->links = array();
        $this->PageLinks = array();
        $this->offsets = array(); // IMPORTANT: Initialiser offsets
        $this->InHeader = false;
        $this->InFooter = false;
        $this->lasth = 0;
        $this->FontFamily = '';
        $this->FontStyle = '';
        $this->FontSizePt = 12;
        $this->underline = false;
        $this->DrawColor = '0 G';
        $this->FillColor = '0 g';
        $this->TextColor = '0 g';
        $this->ColorFlag = false;
        $this->WithAlpha = false;
        $this->ws = 0;
        $this->CoreFonts = array('helvetica');
        
        // Définir les facteurs de conversion (CRITIQUE pour les dimensions)
        switch($unit) {
            case 'pt':
                $this->k = 1;
                break;
            case 'mm':
                $this->k = 72/25.4;
                break;
            case 'cm':
                $this->k = 72/2.54;
                break;
            case 'in':
                $this->k = 72;
                break;
            default:
                $this->Error('Incorrect unit: '.$unit);
        }
        
        // Définir TOUS les formats de page standard (en points)
        $this->StdPageSizes = array(
            'a3' => array(841.89, 1190.55),
            'a4' => array(595.28, 841.89),
            'a5' => array(420.94, 595.28),
            'letter' => array(612, 792),
            'legal' => array(612, 1008)
        );
        
        // Obtenir la taille de page
        $size = $this->_getpagesize($size);
        $this->DefPageSize = $size;
        $this->CurPageSize = $size;
        
        // Définir l'orientation et calculer les dimensions
        $orientation = strtolower($orientation);
        if($orientation=='p' || $orientation=='portrait') {
            $this->DefOrientation = 'P';
            $this->w = $size[0];
            $this->h = $size[1];
        } elseif($orientation=='l' || $orientation=='landscape') {
            $this->DefOrientation = 'L';
            $this->w = $size[1];
            $this->h = $size[0];
        } else {
            $this->Error('Incorrect orientation: '.$orientation);
        }
        
        $this->CurOrientation = $this->DefOrientation;
        
        // IMPORTANT: S'assurer que wPt et hPt sont en points
        $this->wPt = $this->w * $this->k;
        $this->hPt = $this->h * $this->k;
        
        // Vérifier que les dimensions sont raisonnables
        if($this->wPt < 50 || $this->wPt > 14400 || $this->hPt < 50 || $this->hPt > 14400) {
            $this->Error('Page dimensions out of range');
        }
        
        $this->CurRotation = 0;
        
        // Marges par défaut (1 inch = 72 points = 25.4 mm)
        $margin = 28.35/$this->k; // 10 mm
        $this->SetMargins($margin, $margin);
        $this->cMargin = $margin/10;
        $this->LineWidth = .567/$this->k; // 0.2 mm
        $this->SetAutoPageBreak(true, 2*$margin);
        $this->SetDisplayMode('default');
        $this->SetCompression(true);
        $this->PDFVersion = '1.3';
    }

    function SetMargins($left, $top, $right=null) {
        $this->lMargin = $left;
        $this->tMargin = $top;
        if($right===null) $right = $left;
        $this->rMargin = $right;
    }

    function SetAutoPageBreak($auto, $margin=0) {
        $this->AutoPageBreak = $auto;
        $this->bMargin = $margin;
        $this->PageBreakTrigger = $this->h-$margin;
    }

    function SetDisplayMode($zoom, $layout='default') {
        if($zoom=='fullpage' || $zoom=='fullwidth' || $zoom=='real' || $zoom=='default' || !is_string($zoom))
            $this->ZoomMode = $zoom;
        else $this->Error('Incorrect zoom display mode: '.$zoom);
        if($layout=='single' || $layout=='continuous' || $layout=='two' || $layout=='default')
            $this->LayoutMode = $layout;
        else $this->Error('Incorrect layout display mode: '.$layout);
    }

    function SetCompression($compress) {
        if(function_exists('gzcompress'))
            $this->compress = $compress;
        else
            $this->compress = false;
    }

    function AddPage($orientation='', $size='', $rotation=0) {
        if($this->state==3) $this->Error('The document is closed');
        $family = $this->FontFamily;
        $style = $this->FontStyle.($this->underline ? 'U' : '');
        $fontsize = $this->FontSizePt;
        $lw = $this->LineWidth;
        $dc = $this->DrawColor;
        $fc = $this->FillColor;
        $tc = $this->TextColor;
        $cf = $this->ColorFlag;
        if($this->page>0) {
            $this->InFooter = true;
            $this->Footer();
            $this->InFooter = false;
            $this->_endpage();
        }
        $this->_beginpage($orientation,$size,$rotation);
        $this->_out('2 J');
        $this->LineWidth = $lw;
        $this->_out(sprintf('%.2F w',$lw*$this->k));
        if($family) $this->SetFont($family,$style,$fontsize);
        $this->DrawColor = $dc;
        if($dc!='0 G') $this->_out($dc);
        $this->FillColor = $fc;
        if($fc!='0 g') $this->_out($fc);
        $this->TextColor = $tc;
        $this->ColorFlag = $cf;
        $this->InHeader = true;
        $this->Header();
        $this->InHeader = false;
        if($this->LineWidth!=$lw) {
            $this->LineWidth = $lw;
            $this->_out(sprintf('%.2F w',$lw*$this->k));
        }
        if($family) $this->SetFont($family,$style,$fontsize);
        if($this->DrawColor!=$dc) {
            $this->DrawColor = $dc;
            $this->_out($dc);
        }
        if($this->FillColor!=$fc) {
            $this->FillColor = $fc;
            $this->_out($fc);
        }
        $this->TextColor = $tc;
        $this->ColorFlag = $cf;
    }

    function Header() {}
    function Footer() {}

    function SetFont($family, $style='', $size=0) {
        if($family=='') $family = $this->FontFamily;
        else $family = strtolower($family);
        $style = strtoupper($style);
        if(strpos($style,'U')!==false) {
            $this->underline = true;
            $style = str_replace('U','',$style);
        } else $this->underline = false;
        if($style=='IB') $style = 'BI';
        if($size==0) $size = $this->FontSizePt;
        if($this->FontFamily==$family && $this->FontStyle==$style && $this->FontSizePt==$size) return;
        $fontkey = $family.$style;
        if(!isset($this->fonts[$fontkey])) {
            if($family=='helvetica' || $family=='arial') $family = 'helvetica';
            if(in_array($family,$this->CoreFonts)) {
                if($family=='symbol' || $family=='zapfdingbats') $style = '';
                $fontkey = $family.$style;
                if(!isset($this->fonts[$fontkey])) $this->AddFont($family,$style);
            } else $this->Error('Undefined font: '.$family.' '.$style);
        }
        $this->FontFamily = $family;
        $this->FontStyle = $style;
        $this->FontSizePt = $size;
        $this->FontSize = $size/$this->k;
        $this->CurrentFont = &$this->fonts[$fontkey];
        if($this->page>0)
            $this->_out(sprintf('BT /F%d %.2F Tf ET',$this->CurrentFont['i'],$this->FontSizePt));
    }

    function SetFontSize($size) {
        if($this->FontSizePt==$size) return;
        $this->FontSizePt = $size;
        $this->FontSize = $size/$this->k;
        if($this->page>0)
            $this->_out(sprintf('BT /F%d %.2F Tf ET',$this->CurrentFont['i'],$this->FontSizePt));
    }

    function AddFont($family, $style='', $file='', $dir='') {
        $family = strtolower($family);
        if($family=='helvetica' || $family=='arial') $family = 'helvetica';
        $style = strtoupper($style);
        if($style=='IB') $style = 'BI';
        $fontkey = $family.$style;
        if(isset($this->fonts[$fontkey])) return;
        $info = $this->_loadfont($family,$style);
        $info['i'] = count($this->fonts)+1;
        $this->fonts[$fontkey] = $info;
    }

    function Text($x, $y, $txt) {
        if(!isset($this->CurrentFont)) $this->Error('No font has been set');
        $txt = (string)$txt;
        $s = sprintf('BT %.2F %.2F Td (%s) Tj ET',$x*$this->k,($this->h-$y)*$this->k,$this->_escape($txt));
        if($this->underline && $txt!='')
            $s .= ' '.$this->_dounderline($x,$y,$txt);
        if($this->ColorFlag) $s = 'q '.$this->TextColor.' '.$s.' Q';
        $this->_out($s);
    }

    function Cell($w, $h=0, $txt='', $border=0, $ln=0, $align='', $fill=false, $link='') {
        $k = $this->k;
        if($this->y+$h>$this->PageBreakTrigger && !$this->InHeader && !$this->InFooter && $this->AutoPageBreak) {
            $x = $this->x;
            $ws = $this->ws;
            if($ws>0) {
                $this->ws = 0;
                $this->_out('0 Tw');
            }
            $this->AddPage($this->CurOrientation,$this->CurPageSize,$this->CurRotation);
            $this->x = $x;
            if($ws>0) {
                $this->ws = $ws;
                $this->_out(sprintf('%.3F Tw',$ws*$k));
            }
        }
        if($w==0) $w = $this->w-$this->rMargin-$this->x;
        $s = '';
        if($fill || $border==1) {
            if($fill) $op = ($border==1) ? 'B' : 'f';
            else $op = 'S';
            $s = sprintf('%.2F %.2F %.2F %.2F re %s ',$this->x*$k,($this->h-$this->y)*$k,$w*$k,-$h*$k,$op);
        }
        if(is_string($border)) {
            $x = $this->x;
            $y = $this->y;
            if(strpos($border,'L')!==false)
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ',$x*$k,($this->h-$y)*$k,$x*$k,($this->h-($y+$h))*$k);
            if(strpos($border,'T')!==false)
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ',$x*$k,($this->h-$y)*$k,($x+$w)*$k,($this->h-$y)*$k);
            if(strpos($border,'R')!==false)
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ',($x+$w)*$k,($this->h-$y)*$k,($x+$w)*$k,($this->h-($y+$h))*$k);
            if(strpos($border,'B')!==false)
                $s .= sprintf('%.2F %.2F m %.2F %.2F l S ',$x*$k,($this->h-($y+$h))*$k,($x+$w)*$k,($this->h-($y+$h))*$k);
        }
        $txt = (string)$txt;
        if($txt!=='') {
            if(!isset($this->CurrentFont)) $this->Error('No font has been set');
            if($align=='R') $dx = $w-$this->cMargin-$this->GetStringWidth($txt);
            elseif($align=='C') $dx = ($w-$this->GetStringWidth($txt))/2;
            else $dx = $this->cMargin;
            if($this->ColorFlag) $s .= 'q '.$this->TextColor.' ';
            $s .= sprintf('BT %.2F %.2F Td (%s) Tj ET',($this->x+$dx)*$k,($this->h-($this->y+.5*$h+.3*$this->FontSize))*$k,$this->_escape($txt));
            if($this->underline) $s .= ' '.$this->_dounderline($this->x+$dx,$this->y+.5*$h+.3*$this->FontSize,$txt);
            if($this->ColorFlag) $s .= ' Q';
            if($link) $this->Link($this->x+$dx,$this->y+.5*$h-.5*$this->FontSize,$this->GetStringWidth($txt),$this->FontSize,$link);
        }
        if($s) $this->_out($s);
        $this->lasth = $h;
        if($ln>0) {
            $this->y += $h;
            if($ln==1) $this->x = $this->lMargin;
        } else $this->x += $w;
    }

    function MultiCell($w, $h, $txt, $border=0, $align='J', $fill=false) {
        if(!isset($this->CurrentFont)) $this->Error('No font has been set');
        $cw = &$this->CurrentFont['cw'];
        if($w==0) $w = $this->w-$this->rMargin-$this->x;
        $wmax = ($w-2*$this->cMargin)*1000/$this->FontSize;
        $s = str_replace("\r",'',(string)$txt);
        $nb = strlen($s);
        if($nb>0 && $s[$nb-1]=="\n") $nb--;
        $b = 0;
        if($border) {
            if($border==1) {
                $border = 'LTRB';
                $b = 'LRT';
                $b2 = 'LR';
            } else {
                $b2 = '';
                if(strpos($border,'L')!==false) $b2 .= 'L';
                if(strpos($border,'R')!==false) $b2 .= 'R';
                $b = (strpos($border,'T')!==false) ? $b2.'T' : $b2;
            }
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $ns = 0;
        $nl = 1;
        while($i<$nb) {
            $c = $s[$i];
            if($c=="\n") {
                if($this->ws>0) {
                    $this->ws = 0;
                    $this->_out('0 Tw');
                }
                $this->Cell($w,$h,substr($s,$j,$i-$j),$b,2,$align,$fill);
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $ns = 0;
                $nl++;
                if($border && $nl==2) $b = $b2;
                continue;
            }
            if($c==' ') {
                $sep = $i;
                $ls = $l;
                $ns++;
            }
            $l += isset($cw[ord($c)]) ? $cw[ord($c)] : 1000;
            if($l>$wmax) {
                if($sep==-1) {
                    if($i==$j) $i++;
                    if($this->ws>0) {
                        $this->ws = 0;
                        $this->_out('0 Tw');
                    }
                    $this->Cell($w,$h,substr($s,$j,$i-$j),$b,2,$align,$fill);
                } else {
                    if($align=='J') {
                        $this->ws = ($ns>1) ? ($wmax-$ls)/1000*$this->FontSize/($ns-1) : 0;
                        $this->_out(sprintf('%.3F Tw',$this->ws*$this->k));
                    }
                    $this->Cell($w,$h,substr($s,$j,$sep-$j),$b,2,$align,$fill);
                    $i = $sep+1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $ns = 0;
                $nl++;
                if($border && $nl==2) $b = $b2;
            } else $i++;
        }
        if($this->ws>0) {
            $this->ws = 0;
            $this->_out('0 Tw');
        }
        if($border && strpos($border,'B')!==false) $b .= 'B';
        $this->Cell($w,$h,substr($s,$j,$i-$j),$b,2,$align,$fill);
        $this->x = $this->lMargin;
    }

    function Ln($h=null) {
        $this->x = $this->lMargin;
        if($h===null) $this->y += $this->lasth;
        else $this->y += $h;
    }

    function Image($file, $x=null, $y=null, $w=0, $h=0, $type='', $link='') {
        if($file=='') $this->Error('Image file name is empty');
        if(!isset($this->images[$file])) {
            if($type=='') {
                $pos = strrpos($file,'.');
                if(!$pos) $this->Error('Image file has no extension and no type was specified: '.$file);
                $type = substr($file,$pos+1);
            }
            $type = strtolower($type);
            if($type=='jpeg') $type = 'jpg';
            $mtd = '_parse'.$type;
            if(!method_exists($this,$mtd)) $this->Error('Unsupported image type: '.$type);
            $info = $this->$mtd($file);
            $info['i'] = count($this->images)+1;
            $this->images[$file] = $info;
        } else $info = $this->images[$file];
        
        if($x===null) $x = $this->x;
        if($y===null) $y = $this->y;
        if($w==0 && $h==0) {
            $w = -96;
            $h = -96;
        }
        if($w<0) $w = -$info['w']*72/$w/$this->k;
        if($h<0) $h = -$info['h']*72/$h/$this->k;
        if($w==0) $w = $h*$info['w']/$info['h'];
        if($h==0) $h = $w*$info['h']/$info['w'];
        
        if($this->page==0) $this->AddPage();
        $this->_out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /I%d Do Q',$w*$this->k,$h*$this->k,$x*$this->k,($this->h-($y+$h))*$this->k,$info['i']));
        if($link) $this->Link($x,$y,$w,$h,$link);
    }

    function GetStringWidth($s) {
        if(!isset($this->CurrentFont)) $this->Error('No font has been set');
        $cw = &$this->CurrentFont['cw'];
        $w = 0;
        $l = strlen($s);
        for($i=0;$i<$l;$i++)
            $w += isset($cw[ord($s[$i])]) ? $cw[ord($s[$i])] : 1000;
        return $w*$this->FontSize/1000;
    }

    function SetX($x) {
        if($x>=0) $this->x = $x;
        else $this->x = $this->w+$x;
    }

    function SetY($y, $resetX=true) {
        if($y>=0) $this->y = $y;
        else $this->y = $this->h+$y;
        if($resetX) $this->x = $this->lMargin;
    }

    function SetXY($x, $y) {
        $this->SetX($x);
        $this->SetY($y,false);
    }

    function Output($dest='', $name='', $isUTF8=false) {
        $this->Close();
        if($dest=='') {
            if($name=='') {
                $name = 'doc.pdf';
                $dest = 'I';
            } else $dest = 'F';
        }
        switch($dest) {
            case 'I':
                $this->_checkoutput();
                if(PHP_SAPI!='cli')
                    header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="'.$name.'"');
                header('Cache-Control: private, max-age=0, must-revalidate');
                header('Pragma: public');
                echo $this->buffer;
                break;
            case 'D':
                $this->_checkoutput();
                header('Content-Type: application/x-download');
                header('Content-Disposition: attachment; filename="'.$name.'"');
                header('Cache-Control: private, max-age=0, must-revalidate');
                header('Pragma: public');
                echo $this->buffer;
                break;
            case 'F':
                $f = fopen($name,'wb');
                if(!$f) $this->Error('Unable to create output file: '.$name);
                fwrite($f,$this->buffer,strlen($this->buffer));
                fclose($f);
                break;
            case 'S':
                return $this->buffer;
            default:
                $this->Error('Incorrect output destination: '.$dest);
        }
        return '';
    }

    function Close() {
        if($this->state==3) return;
        if($this->page==0) $this->AddPage();
        $this->InFooter = true;
        $this->Footer();
        $this->InFooter = false;
        $this->_endpage();
        $this->_enddoc();
    }

    function SetTextColor($r, $g=null, $b=null) {
        if(($r==0 && $g==0 && $b==0) || $g===null)
            $this->TextColor = sprintf('%.3F g',$r/255);
        else
            $this->TextColor = sprintf('%.3F %.3F %.3F rg',$r/255,$g/255,$b/255);
        $this->ColorFlag = ($this->FillColor!=$this->TextColor);
    }

    function SetDrawColor($r, $g=null, $b=null) {
        if(($r==0 && $g==0 && $b==0) || $g===null)
            $this->DrawColor = sprintf('%.3F G',$r/255);
        else
            $this->DrawColor = sprintf('%.3F %.3F %.3F RG',$r/255,$g/255,$b/255);
        if($this->page>0) $this->_out($this->DrawColor);
    }

    function SetFillColor($r, $g=null, $b=null) {
        if(($r==0 && $g==0 && $b==0) || $g===null)
            $this->FillColor = sprintf('%.3F g',$r/255);
        else
            $this->FillColor = sprintf('%.3F %.3F %.3F rg',$r/255,$g/255,$b/255);
        $this->ColorFlag = ($this->FillColor!=$this->TextColor);
        if($this->page>0) $this->_out($this->FillColor);
    }

    function SetLineWidth($width) {
        $this->LineWidth = $width;
        if($this->page>0) $this->_out(sprintf('%.2F w',$width*$this->k));
    }

    function Line($x1, $y1, $x2, $y2) {
        $this->_out(sprintf('%.2F %.2F m %.2F %.2F l S',$x1*$this->k,($this->h-$y1)*$this->k,$x2*$this->k,($this->h-$y2)*$this->k));
    }

    function Link($x, $y, $w, $h, $link) {
        if(!isset($this->PageLinks[$this->page]))
            $this->PageLinks[$this->page] = array();
        $this->PageLinks[$this->page][] = array($x*$this->k,$this->hPt-$y*$this->k,$w*$this->k,$h*$this->k,$link);
    }

    function Rect($x, $y, $w, $h, $style='') {
        if($style=='F') $op = 'f';
        elseif($style=='FD' || $style=='DF') $op = 'B';
        else $op = 'S';
        $this->_out(sprintf('%.2F %.2F %.2F %.2F re %s',$x*$this->k,($this->h-$y)*$this->k,$w*$this->k,-$h*$this->k,$op));
    }

    function Error($msg) {
        die('<b>FPDF error:</b> '.$msg);
    }

    protected function _getpagesize($size) {
        if(is_string($size)) {
            $size = strtolower($size);
            if(!isset($this->StdPageSizes[$size]))
                $this->Error('Unknown page size: '.$size);
            $a = $this->StdPageSizes[$size];
            // IMPORTANT: Les dimensions doivent être en unités utilisateur, pas en points
            return array($a[0]/$this->k, $a[1]/$this->k);
        } else {
            // Dimensions personnalisées
            if($size[0]>$size[1])
                return array($size[1], $size[0]);
            else
                return $size;
        }
    }

    protected function _beginpage($orientation, $size, $rotation) {
        $this->page++;
        $this->pages[$this->page] = '';
        $this->state = 2;
        $this->x = $this->lMargin;
        $this->y = $this->tMargin;
        $this->FontFamily = '';
        
        if($orientation=='')
            $orientation = $this->DefOrientation;
        else
            $orientation = strtoupper($orientation[0]);
        
        if($size=='')
            $size = $this->DefPageSize;
        else
            $size = $this->_getpagesize($size);
        
        if($orientation!=$this->CurOrientation || $size[0]!=$this->CurPageSize[0] || $size[1]!=$this->CurPageSize[1]) {
            if($orientation=='P') {
                $this->w = $size[0];
                $this->h = $size[1];
            } else {
                $this->w = $size[1];
                $this->h = $size[0];
            }
            $this->wPt = $this->w*$this->k;
            $this->hPt = $this->h*$this->k;
            $this->PageBreakTrigger = $this->h-$this->bMargin;
            $this->CurOrientation = $orientation;
            $this->CurPageSize = $size;
        }
        
        // Stocker les dimensions de la page pour l'objet Page
        if($orientation!=$this->DefOrientation || $size[0]!=$this->DefPageSize[0] || $size[1]!=$this->DefPageSize[1])
            $this->PageInfo[$this->page]['size'] = array($this->wPt, $this->hPt);
        
        if($rotation!=0) {
            if($rotation%90!=0)
                $this->Error('Incorrect rotation value: '.$rotation);
            $this->PageInfo[$this->page]['rotation'] = $rotation;
        }
        $this->CurRotation = $rotation;
    }

    protected function _endpage() {
        $this->state = 1;
    }

    protected function _loadfont($family, $style) {
        $fontkey = $family.$style;
        if($family=='helvetica' || $family=='arial') {
            $info = array(
                'type' => 'core',
                'name' => 'Helvetica'.($style=='B' ? '-Bold' : ($style=='I' ? '-Oblique' : ($style=='BI' ? '-BoldOblique' : ''))),
                'up' => -100,
                'ut' => 50,
                'cw' => array(
                    32=>278,33=>278,34=>355,35=>556,36=>556,37=>889,38=>667,39=>191,40=>333,41=>333,
                    42=>389,43=>584,44=>278,45=>333,46=>278,47=>278,48=>556,49=>556,50=>556,51=>556,
                    52=>556,53=>556,54=>556,55=>556,56=>556,57=>556,58=>278,59=>278,60=>584,61=>584,
                    62=>584,63=>556,64=>1015,65=>667,66=>667,67=>722,68=>722,69=>667,70=>611,71=>778,
                    72=>722,73=>278,74=>500,75=>667,76=>556,77=>833,78=>722,79=>778,80=>667,81=>778,
                    82=>722,83=>667,84=>611,85=>722,86=>667,87=>944,88=>667,89=>667,90=>611,91=>278,
                    92=>278,93=>278,94=>469,95=>556,96=>333,97=>556,98=>556,99=>500,100=>556,101=>556,
                    102=>278,103=>556,104=>556,105=>222,106=>222,107=>500,108=>222,109=>833,110=>556,
                    111=>556,112=>556,113=>556,114=>333,115=>500,116=>278,117=>556,118=>500,119=>722,
                    120=>500,121=>500,122=>500,123=>334,124=>260,125=>334,126=>584
                )
            );
        } else {
            $this->Error('Undefined font: '.$family);
        }
        return $info;
    }

    protected function _escape($s) {
        $s = str_replace('\\','\\\\',$s);
        $s = str_replace('(','\\(',$s);
        $s = str_replace(')','\\)',$s);
        $s = str_replace("\r",'\\r',$s);
        return $s;
    }

    protected function _putstream($data) {
        $this->_put('stream');
        $this->_put($data);
        $this->_put('endstream');
    }

    protected function _out($s) {
        if($this->state==2)
            $this->pages[$this->page] .= $s."\n";
        elseif($this->state==1)
            $this->_put($s);
        else
            $this->Error('No page has been added yet');
    }

    protected function _put($s) {
        $this->buffer .= $s."\n";
    }

    protected function _getoffset() {
        return strlen($this->buffer);
    }

    protected function _newobj($n=null) {
        if($n===null)
            $n = ++$this->n;
        $this->offsets[$n] = $this->_getoffset();
        $this->_put($n.' 0 obj');
    }

    protected function _dounderline($x, $y, $txt) {
        $up = $this->CurrentFont['up'];
        $ut = $this->CurrentFont['ut'];
        $w = $this->GetStringWidth($txt)+$this->ws*substr_count($txt,' ');
        return sprintf('%.2F %.2F %.2F %.2F re f',$x*$this->k,($this->h-($y-$up/1000*$this->FontSize))*$this->k,$w*$this->k,-$ut/1000*$this->FontSizePt);
    }

    protected function _parsejpg($file) {
        $a = getimagesize($file);
        if(!$a)
            $this->Error('Missing or incorrect image file: '.$file);
        if($a[2]!=2)
            $this->Error('Not a JPEG file: '.$file);
        if(!isset($a['channels']) || $a['channels']==3)
            $colspace = 'DeviceRGB';
        elseif($a['channels']==4)
            $colspace = 'DeviceCMYK';
        else
            $colspace = 'DeviceGray';
        $bpc = isset($a['bits']) ? $a['bits'] : 8;
        $data = file_get_contents($file);
        return array('w'=>$a[0], 'h'=>$a[1], 'cs'=>$colspace, 'bpc'=>$bpc, 'f'=>'DCTDecode', 'data'=>$data);
    }

    protected function _parsepng($file) {
        $f = fopen($file,'rb');
        if(!$f)
            $this->Error('Can\'t open image file: '.$file);
        $info = $this->_parsepngstream($f,$file);
        fclose($f);
        return $info;
    }

    protected function _parsepngstream($f, $file) {
        if($this->_readstream($f,8)!=chr(137).'PNG'.chr(13).chr(10).chr(26).chr(10))
            $this->Error('Not a PNG file: '.$file);
        $this->_readstream($f,4);
        if($this->_readstream($f,4)!='IHDR')
            $this->Error('Incorrect PNG file: '.$file);
        $w = $this->_readint($f);
        $h = $this->_readint($f);
        $bpc = ord($this->_readstream($f,1));
        if($bpc>8)
            $this->Error('16-bit depth not supported: '.$file);
        $ct = ord($this->_readstream($f,1));
        if($ct==0 || $ct==4)
            $colspace = 'DeviceGray';
        elseif($ct==2 || $ct==6)
            $colspace = 'DeviceRGB';
        elseif($ct==3)
            $colspace = 'Indexed';
        else
            $this->Error('Unknown color type: '.$file);
        if(ord($this->_readstream($f,1))!=0)
            $this->Error('Unknown compression method: '.$file);
        if(ord($this->_readstream($f,1))!=0)
            $this->Error('Unknown filter method: '.$file);
        if(ord($this->_readstream($f,1))!=0)
            $this->Error('Interlacing not supported: '.$file);
        $this->_readstream($f,4);
        $dp = '/Predictor 15 /Colors '.($colspace=='DeviceRGB' ? 3 : 1).' /BitsPerComponent '.$bpc.' /Columns '.$w;
        $pal = '';
        $trns = '';
        $data = '';
        do {
            $n = $this->_readint($f);
            $type = $this->_readstream($f,4);
            if($type=='PLTE') {
                $pal = $this->_readstream($f,$n);
                $this->_readstream($f,4);
            } elseif($type=='tRNS') {
                $t = $this->_readstream($f,$n);
                if($ct==0)
                    $trns = array(ord(substr($t,1,1)));
                elseif($ct==2)
                    $trns = array(ord(substr($t,1,1)), ord(substr($t,3,1)), ord(substr($t,5,1)));
                else {
                    $pos = strpos($t,chr(0));
                    if($pos!==false)
                        $trns = array($pos);
                }
                $this->_readstream($f,4);
            } elseif($type=='IDAT') {
                $data .= $this->_readstream($f,$n);
                $this->_readstream($f,4);
            } elseif($type=='IEND')
                break;
            else
                $this->_readstream($f,$n+4);
        } while($n);
        
        if($colspace=='Indexed' && empty($pal))
            $this->Error('Missing palette in '.$file);
        $info = array('w'=>$w, 'h'=>$h, 'cs'=>$colspace, 'bpc'=>$bpc, 'f'=>'FlateDecode', 'dp'=>$dp, 'pal'=>$pal, 'trns'=>$trns);
        if($ct>=4) {
            if(@function_exists('gzuncompress')) {
                $data = gzuncompress($data);
                if($data===false)
                    $this->Error('Invalid PNG data in '.$file);
            } else
                $this->Error('Zlib not available, can\'t handle alpha channel: '.$file);
            $color = '';
            $alpha = '';
            if($ct==4) {
                $len = 2*$w;
                for($i=0;$i<$h;$i++) {
                    $pos = (1+$len)*$i;
                    $color .= $data[$pos];
                    $alpha .= $data[$pos];
                    $line = substr($data,$pos+1,$len);
                    $color .= preg_replace('/(.)./s','$1',$line);
                    $alpha .= preg_replace('/.(.)/s','$1',$line);
                }
            } else {
                $len = 4*$w;
                for($i=0;$i<$h;$i++) {
                    $pos = (1+$len)*$i;
                    $color .= $data[$pos];
                    $alpha .= $data[$pos];
                    $line = substr($data,$pos+1,$len);
                    $color .= preg_replace('/(.{3})./s','$1',$line);
                    $alpha .= preg_replace('/.{3}(.)/s','$1',$line);
                }
            }
            unset($data);
            $data = gzcompress($color);
            $info['smask'] = gzcompress($alpha);
            $this->WithAlpha = true;
            if($this->PDFVersion<'1.4')
                $this->PDFVersion = '1.4';
        }
        $info['data'] = $data;
        return $info;
    }

    protected function _readstream($f, $n) {
        $res = '';
        while($n>0 && !feof($f)) {
            $s = fread($f,$n);
            if($s===false)
                $this->Error('Error while reading stream');
            $n -= strlen($s);
            $res .= $s;
        }
        if($n>0)
            $this->Error('Unexpected end of stream');
        return $res;
    }

    protected function _readint($f) {
        $a = unpack('N',fread($f,4));
        return $a[1];
    }

    protected function _checkoutput() {
        if(PHP_SAPI!='cli') {
            if(headers_sent($file,$line))
                $this->Error("Some data has already been output, can't send PDF file (output started at $file:$line)");
        }
        if(ob_get_length()) {
            if(!@ob_end_clean())
                $this->Error('Some data has already been output, can\'t send PDF file');
        }
    }

    protected function _putinfo() {
        $this->_put('/Producer '.$this->_textstring('FPDF '.FPDF_VERSION));
        $this->_put('/CreationDate '.$this->_textstring('D:'.@date('YmdHis')));
    }

    protected function _putcatalog() {
        $n = $this->PageInfo[1]['n'];
        $this->_put('/Type /Catalog');
        $this->_put('/Pages 1 0 R');
        if($this->ZoomMode=='fullpage')
            $this->_put('/OpenAction ['.$n.' 0 R /Fit]');
        elseif($this->ZoomMode=='fullwidth')
            $this->_put('/OpenAction ['.$n.' 0 R /FitH null]');
        elseif($this->ZoomMode=='real')
            $this->_put('/OpenAction ['.$n.' 0 R /XYZ null null 1]');
        elseif(!is_string($this->ZoomMode))
            $this->_put('/OpenAction ['.$n.' 0 R /XYZ null null '.sprintf('%.2F',$this->ZoomMode/100).']');
        if($this->LayoutMode=='single')
            $this->_put('/PageLayout /SinglePage');
        elseif($this->LayoutMode=='continuous')
            $this->_put('/PageLayout /OneColumn');
        elseif($this->LayoutMode=='two')
            $this->_put('/PageLayout /TwoColumnLeft');
    }

    protected function _putheader() {
        $this->_put('%PDF-'.$this->PDFVersion);
    }

    protected function _puttrailer() {
        $this->_put('/Size '.($this->n+1));
        $this->_put('/Root '.$this->n.' 0 R');
        $this->_put('/Info '.($this->n-1).' 0 R');
    }

    protected function _enddoc() {
        $this->state = 0;
        $this->_putheader();
        $this->_putpages();
        $this->_putresources();
        // Info
        $this->_newobj();
        $this->_put('<<');
        $this->_putinfo();
        $this->_put('>>');
        $this->_put('endobj');
        // Catalog
        $this->_newobj();
        $this->_put('<<');
        $this->_putcatalog();
        $this->_put('>>');
        $this->_put('endobj');
        // Cross-ref
        $offset = $this->_getoffset();
        $this->_put('xref');
        $this->_put('0 '.($this->n+1));
        $this->_put('0000000000 65535 f ');
        for($i=1;$i<=$this->n;$i++)
            $this->_put(sprintf('%010d 00000 n ',$this->offsets[$i]));
        // Trailer
        $this->_put('trailer');
        $this->_put('<<');
        $this->_puttrailer();
        $this->_put('>>');
        $this->_put('startxref');
        $this->_put($offset);
        $this->_put('%%EOF');
        $this->state = 3;
    }

    protected function _putpages() {
        $nb = $this->page;
        // Numérotation des pages
        for($n=1;$n<=$nb;$n++)
            $this->PageInfo[$n]['n'] = $this->n+1+2*($n-1);
        // Objets Page
        for($n=1;$n<=$nb;$n++) {
            $this->_newobj();
            $this->_put('<</Type /Page');
            $this->_put('/Parent 1 0 R');
            
            // IMPORTANT: S'assurer que les dimensions sont valides
            if(isset($this->PageInfo[$n]['size'])) {
                $w = $this->PageInfo[$n]['size'][0];
                $h = $this->PageInfo[$n]['size'][1];
            } else {
                $w = $this->wPt;
                $h = $this->hPt;
            }
            
            // Vérifier que les dimensions sont dans les limites acceptables
            if($w < 3 || $w > 14400 || $h < 3 || $h > 14400) {
                $this->Error('Invalid page dimensions');
            }
            
            $this->_put(sprintf('/MediaBox [0 0 %.2F %.2F]', $w, $h));
            
            if(isset($this->PageInfo[$n]['rotation']))
                $this->_put('/Rotate '.$this->PageInfo[$n]['rotation']);
            $this->_put('/Resources 2 0 R');
            if(isset($this->PageLinks[$n])) {
                $annots = '/Annots [';
                foreach($this->PageLinks[$n] as $pl) {
                    $rect = sprintf('%.2F %.2F %.2F %.2F',$pl[0],$pl[1],$pl[0]+$pl[2],$pl[1]-$pl[3]);
                    $annots .= '<</Type /Annot /Subtype /Link /Rect ['.$rect.'] /Border [0 0 0] ';
                    if(is_string($pl[4]))
                        $annots .= '/A <</S /URI /URI '.$this->_textstring($pl[4]).'>>>>';
                    else {
                        $l = $this->links[$pl[4]];
                        if(isset($this->PageInfo[$l[0]]['size']))
                            $h = $this->PageInfo[$l[0]]['size'][1];
                        else
                            $h = $this->hPt;
                        $annots .= sprintf('/Dest [%d 0 R /XYZ 0 %.2F null]>>',$this->PageInfo[$l[0]]['n'],$h-$l[1]*$this->k);
                    }
                }
                $this->_put($annots.']');
            }
            if($this->WithAlpha)
                $this->_put('/Group <</Type /Group /S /Transparency /CS /DeviceRGB>>');
            $this->_put('/Contents '.($this->n+1).' 0 R>>');
            $this->_put('endobj');
            // Contenu de la page
            $p = isset($this->pages[$n]) ? $this->pages[$n] : '';
            if($this->compress && $p)
                $p = gzcompress($p);
            $this->_newobj();
            $this->_put('<<'.(($this->compress && $p) ? '/Filter /FlateDecode ' : '').'  /Length '.strlen($p).'>>');
            $this->_putstream($p);
            $this->_put('endobj');
        }
        // Objet Pages
        $this->offsets[1] = $this->_getoffset();
        $this->_put('1 0 obj');
        $this->_put('<</Type /Pages');
        $kids = '/Kids [';
        for($n=1;$n<=$nb;$n++)
            $kids .= $this->PageInfo[$n]['n'].' 0 R ';
        $this->_put($kids.']');
        $this->_put('/Count '.$nb);
        $this->_put(sprintf('/MediaBox [0 0 %.2F %.2F]',$this->wPt,$this->hPt));
        $this->_put('>>');
        $this->_put('endobj');
    }

    protected function _putfonts() {
        foreach($this->fonts as $k=>$font) {
            $this->_newobj();
            $this->fonts[$k]['n'] = $this->n;
            $this->_put('<</Type /Font');
            if($font['type']=='core') {
                $this->_put('/BaseFont /'.$font['name']);
                $this->_put('/Subtype /Type1');
                if($font['name']!='Symbol' && $font['name']!='ZapfDingbats')
                    $this->_put('/Encoding /WinAnsiEncoding');
                $this->_put('>>');
                $this->_put('endobj');
            } else {
                $this->Error('Unsupported font type: '.$font['type']);
            }
        }
    }

    protected function _putimages() {
        foreach(array_keys($this->images) as $file) {
            $this->_putimage($this->images[$file]);
            unset($this->images[$file]['data']);
            unset($this->images[$file]['smask']);
        }
    }

    protected function _putimage(&$info) {
        $this->_newobj();
        $info['n'] = $this->n;
        $this->_put('<</Type /XObject');
        $this->_put('/Subtype /Image');
        $this->_put('/Width '.$info['w']);
        $this->_put('/Height '.$info['h']);
        if($info['cs']=='Indexed')
            $this->_put('/ColorSpace [/Indexed /DeviceRGB '.(strlen($info['pal'])/3-1).' '.($this->n+1).' 0 R]');
        else {
            $this->_put('/ColorSpace /'.$info['cs']);
            if($info['cs']=='DeviceCMYK')
                $this->_put('/Decode [1 0 1 0 1 0 1 0]');
        }
        $this->_put('/BitsPerComponent '.$info['bpc']);
        if(isset($info['f']))
            $this->_put('/Filter /'.$info['f']);
        if(isset($info['dp']))
            $this->_put('/DecodeParms <<'.$info['dp'].'>>');
        if(isset($info['trns']) && is_array($info['trns'])) {
            $trns = '';
            for($i=0;$i<count($info['trns']);$i++)
                $trns .= $info['trns'][$i].' '.$info['trns'][$i].' ';
            $this->_put('/Mask ['.$trns.']');
        }
        if(isset($info['smask']))
            $this->_put('/SMask '.($this->n+1).' 0 R');
        $this->_put('/Length '.strlen($info['data']).'>>');
        $this->_putstream($info['data']);
        $this->_put('endobj');
        if(isset($info['smask'])) {
            $dp = '/Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns '.$info['w'];
            $smask = array('w'=>$info['w'], 'h'=>$info['h'], 'cs'=>'DeviceGray', 'bpc'=>8, 'f'=>$info['f'], 'dp'=>$dp, 'data'=>$info['smask']);
            $this->_putimage($smask);
        }
        if($info['cs']=='Indexed') {
            $filter = ($this->compress) ? '/Filter /FlateDecode ' : '';
            $pal = ($this->compress) ? gzcompress($info['pal']) : $info['pal'];
            $this->_newobj();
            $this->_put('<<'.$filter.'/Length '.strlen($pal).'>>');
            $this->_putstream($pal);
            $this->_put('endobj');
        }
    }

    protected function _putresources() {
        $this->_putfonts();
        $this->_putimages();
        $this->offsets[2] = $this->_getoffset();
        $this->_put('2 0 obj');
        $this->_put('<<');
        $this->_putresourcedict();
        $this->_put('>>');
        $this->_put('endobj');
    }

    protected function _putresourcedict() {
        $this->_put('/ProcSet [/PDF /Text /ImageB /ImageC /ImageI]');
        $this->_put('/Font <<');
        foreach($this->fonts as $font)
            $this->_put('/F'.$font['i'].' '.$font['n'].' 0 R');
        $this->_put('>>');
        $this->_put('/XObject <<');
        foreach($this->images as $image)
            $this->_put('/I'.$image['i'].' '.$image['n'].' 0 R');
        $this->_put('>>');
    }

    protected function _textstring($s) {
        return '('.$this->_escape($s).')';
    }
}

define('FPDF_VERSION', '1.86');