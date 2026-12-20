{{-- jsPDF receipt (shared by the admin Receipt page and the parent page). Defines pdf_generate(data). --}}
    var height = 20;
    function pdf_generate(data){
      console.log(data);
      height = 20;
      var doc = new jsPDF("p", "mm", "a4");
      doc.setFontSize("15");
      doc.setFontType("bold");
      doc.text(105, height, data.header.name, null, null, 'center');
      doc.setFontSize("10");
      doc.setFontType("normal");
      data.header.lines.forEach(function (line) {
        doc.text(105, height+=4, line, null, null, 'center');
      });
      doc.setFontSize("18");
      doc.setFontType("bold");
      doc.text(105, height+=18, "OFFICIAL RECEIPT", null, null, 'center');
      doc.setFontSize("12");
      doc.text(20, height+=13, "Receipt No", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.receipt_no, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "Receipt Date", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.date_print, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "Received From", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.student_name, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "For", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.for, null, null, '');
      
      doc.setDrawColor(0);
      doc.setFontSize("10");
      doc.setFontType("bold");
      doc.line(20, height+=10, 191, height);
      doc.text(21, height+=7, 'No.');
      doc.text(41, height, 'Item');
      doc.text(190, height, 'Amount (RM)', null, null, 'right');
      doc.line(20, height+=6, 191, height);
      var index = 1;
		  data.item.forEach(function (row) {
        doc.setFontType("normal");
        doc.text(21, height+=8, index.toFixed()+'.');
        doc.text(190, height, Number(row.cost).toFixed(2), null, null, 'right');
        // A long name (many dates) goes on to the next line.
        doc.splitTextToSize(row.item_name, 115).forEach(function (part, i) { doc.text(41, i ? height += 4 : height, part); });
        index++;
      });
      index-=1;
      //footer
      height = 225;
      doc.setFontSize("10");
      doc.setFontType("bold");
      doc.text(21, height, data.total_english);
      doc.line(20, height+=2, 191, height);
      doc.line(20, height+=1, 191, height);
      doc.setFontSize("12");
      doc.text(21, height+=6, 'Item Total :  ' + index.toFixed());
      doc.text(155, height, "Subtotal :", null, null, 'right');
      doc.text(190, height, "RM "+ Number(data.total).toFixed(2), null, null, 'right');
      doc.line(135, height+=2, 191, height);
      doc.line(135, height+=1, 191, height);
      doc.setFontSize("10");
      doc.text(21, 280, "This is computer generated receipt no signature required.");
      
      // var string = doc.output('datauristring');
      // var iframe = "<iframe width='100%' id='iframe11' height='100%' src='" + string + "'></iframe>"
      // var x = window.open();
      // x.document.open();
      // x.document.write(iframe);
      // x.document.close(); 
      doc.save(data.student_name+'('+data.for+').pdf');
      //location.reload();
    }
