/*
   Licensed to the Apache Software Foundation (ASF) under one or more
   contributor license agreements.  See the NOTICE file distributed with
   this work for additional information regarding copyright ownership.
   The ASF licenses this file to You under the Apache License, Version 2.0
   (the "License"); you may not use this file except in compliance with
   the License.  You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.
*/
var showControllersOnly = false;
var seriesFilter = "";
var filtersOnlySampleSeries = true;

/*
 * Add header in statistics table to group metrics by category
 * format
 *
 */
function summaryTableHeader(header) {
    var newRow = header.insertRow(-1);
    newRow.className = "tablesorter-no-sort";
    var cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Requests";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 3;
    cell.innerHTML = "Executions";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 7;
    cell.innerHTML = "Response Times (ms)";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 1;
    cell.innerHTML = "Throughput";
    newRow.appendChild(cell);

    cell = document.createElement('th');
    cell.setAttribute("data-sorter", false);
    cell.colSpan = 2;
    cell.innerHTML = "Network (KB/sec)";
    newRow.appendChild(cell);
}

/*
 * Populates the table identified by id parameter with the specified data and
 * format
 *
 */
function createTable(table, info, formatter, defaultSorts, seriesIndex, headerCreator) {
    var tableRef = table[0];

    // Create header and populate it with data.titles array
    var header = tableRef.createTHead();

    // Call callback is available
    if(headerCreator) {
        headerCreator(header);
    }

    var newRow = header.insertRow(-1);
    for (var index = 0; index < info.titles.length; index++) {
        var cell = document.createElement('th');
        cell.innerHTML = info.titles[index];
        newRow.appendChild(cell);
    }

    var tBody;

    // Create overall body if defined
    if(info.overall){
        tBody = document.createElement('tbody');
        tBody.className = "tablesorter-no-sort";
        tableRef.appendChild(tBody);
        var newRow = tBody.insertRow(-1);
        var data = info.overall.data;
        for(var index=0;index < data.length; index++){
            var cell = newRow.insertCell(-1);
            cell.innerHTML = formatter ? formatter(index, data[index]): data[index];
        }
    }

    // Create regular body
    tBody = document.createElement('tbody');
    tableRef.appendChild(tBody);

    var regexp;
    if(seriesFilter) {
        regexp = new RegExp(seriesFilter, 'i');
    }
    // Populate body with data.items array
    for(var index=0; index < info.items.length; index++){
        var item = info.items[index];
        if((!regexp || filtersOnlySampleSeries && !info.supportsControllersDiscrimination || regexp.test(item.data[seriesIndex]))
                &&
                (!showControllersOnly || !info.supportsControllersDiscrimination || item.isController)){
            if(item.data.length > 0) {
                var newRow = tBody.insertRow(-1);
                for(var col=0; col < item.data.length; col++){
                    var cell = newRow.insertCell(-1);
                    cell.innerHTML = formatter ? formatter(col, item.data[col]) : item.data[col];
                }
            }
        }
    }

    // Add support of columns sort
    table.tablesorter({sortList : defaultSorts});
}

$(document).ready(function() {

    // Customize table sorter default options
    $.extend( $.tablesorter.defaults, {
        theme: 'blue',
        cssInfoBlock: "tablesorter-no-sort",
        widthFixed: true,
        widgets: ['zebra']
    });

    var data = {"OkPercent": 17.323529411764707, "KoPercent": 82.67647058823529};
    var dataset = [
        {
            "label" : "FAIL",
            "data" : data.KoPercent,
            "color" : "#FF6347"
        },
        {
            "label" : "PASS",
            "data" : data.OkPercent,
            "color" : "#9ACD32"
        }];
    $.plot($("#flot-requests-summary"), dataset, {
        series : {
            pie : {
                show : true,
                radius : 1,
                label : {
                    show : true,
                    radius : 3 / 4,
                    formatter : function(label, series) {
                        return '<div style="font-size:8pt;text-align:center;padding:2px;color:white;">'
                            + label
                            + '<br/>'
                            + Math.round10(series.percent, -2)
                            + '%</div>';
                    },
                    background : {
                        opacity : 0.5,
                        color : '#000'
                    }
                }
            }
        },
        legend : {
            show : true
        }
    });

    // Creates APDEX table
    createTable($("#apdexTable"), {"supportsControllersDiscrimination": true, "overall": {"data": [0.008088235294117648, 500, 1500, "Total"], "isController": false}, "titles": ["Apdex", "T (Toleration threshold)", "F (Frustration threshold)", "Label"], "items": [{"data": [0.0035, 500, 1500, "GET /dashboard"], "isController": false}, {"data": [0.007, 500, 1500, "GET /my-line"], "isController": false}, {"data": [0.01, 500, 1500, "GET /my-account"], "isController": false}, {"data": [0.0275, 500, 1500, "00 GET /login (CSRF)"], "isController": false}, {"data": [0.0075, 500, 1500, "01 POST /login"], "isController": false}]}, function(index, item){
        switch(index){
            case 0:
                item = item.toFixed(3);
                break;
            case 1:
            case 2:
                item = formatDuration(item);
                break;
        }
        return item;
    }, [[0, 0]], 3);

    // Create statistics table
    createTable($("#statisticsTable"), {"supportsControllersDiscrimination": true, "overall": {"data": ["Total", 3400, 2811, 82.67647058823529, 5407.133235294119, 0, 30019, 2.0, 28246.700000000004, 30009.0, 30017.0, 20.99128244387919, 201.79375741833465, 5.119386471890203], "isController": false}, "titles": ["Label", "#Samples", "FAIL", "Error %", "Average", "Min", "Max", "Median", "90th pct", "95th pct", "99th pct", "Transactions/s", "Received", "Sent"], "items": [{"data": ["GET /dashboard", 1000, 892, 89.2, 4251.791000000003, 0, 30018, 2.0, 26155.5, 30009.0, 30017.0, 6.3477554336786515, 48.72016976476805, 1.2655589436700183], "isController": false}, {"data": ["GET /my-line", 1000, 898, 89.8, 3547.376999999998, 0, 30018, 2.0, 14436.799999999987, 30004.0, 30012.0, 6.4148208019808965, 49.581810063971794, 1.3948100691838423], "isController": false}, {"data": ["GET /my-account", 1000, 893, 89.3, 2969.5510000000013, 0, 30019, 2.0, 6222.2, 28331.799999999996, 30012.0, 6.678465288676662, 50.28581744415133, 1.6470765018198816], "isController": false}, {"data": ["00 GET /login (CSRF)", 200, 16, 8.0, 16514.510000000006, 268, 30019, 15161.0, 29328.8, 30015.0, 30017.0, 3.3657001497736565, 156.89881758746614, 0.695490382511822], "isController": false}, {"data": ["01 POST /login", 200, 112, 56.0, 21563.159999999996, 1, 30019, 29660.0, 30015.9, 30017.0, 30018.99, 2.2943673282092463, 4.904826327148101, 1.4275266720201905], "isController": false}]}, function(index, item){
        switch(index){
            // Errors pct
            case 3:
                item = item.toFixed(2) + '%';
                break;
            // Mean
            case 4:
            // Mean
            case 7:
            // Median
            case 8:
            // Percentile 1
            case 9:
            // Percentile 2
            case 10:
            // Percentile 3
            case 11:
            // Throughput
            case 12:
            // Kbytes/s
            case 13:
            // Sent Kbytes/s
                item = item.toFixed(2);
                break;
        }
        return item;
    }, [[0, 0]], 0, summaryTableHeader);

    // Create error table
    createTable($("#errorsTable"), {"supportsControllersDiscrimination": false, "titles": ["Type of error", "Number of errors", "% in errors", "% in all samples"], "items": [{"data": ["Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 397, 14.123087869085735, 11.676470588235293], "isController": false}, {"data": ["Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 2126, 75.63144788331554, 62.529411764705884], "isController": false}, {"data": ["Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 288, 10.245464247598719, 8.470588235294118], "isController": false}]}, function(index, item){
        switch(index){
            case 2:
            case 3:
                item = item.toFixed(2) + '%';
                break;
        }
        return item;
    }, [[1, 1]]);

        // Create top5 errors by sampler
    createTable($("#top5ErrorsBySamplerTable"), {"supportsControllersDiscrimination": false, "overall": {"data": ["Total", 3400, 2811, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 2126, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 397, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 288, "", "", "", ""], "isController": false}, "titles": ["Sample", "#Samples", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors", "Error", "#Errors"], "items": [{"data": ["GET /dashboard", 1000, 892, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 707, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 104, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 81, "", "", "", ""], "isController": false}, {"data": ["GET /my-line", 1000, 898, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 710, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 135, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 53, "", "", "", ""], "isController": false}, {"data": ["GET /my-account", 1000, 893, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 696, "Test failed: code expected to equal /\\n\\n****** received  : [[[302]]]\\n\\n****** comparison: [[[200]]]\\n\\n/", 158, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 39, "", "", "", ""], "isController": false}, {"data": ["00 GET /login (CSRF)", 200, 16, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 16, "", "", "", "", "", "", "", ""], "isController": false}, {"data": ["01 POST /login", 200, 112, "Non HTTP response code: java.net.SocketTimeoutException/Non HTTP response message: Read timed out", 99, "Non HTTP response code: org.apache.http.conn.HttpHostConnectException/Non HTTP response message: Connect to 127.0.0.1:8765 [/127.0.0.1] failed: Connection refused: getsockopt", 13, "", "", "", "", "", ""], "isController": false}]}, function(index, item){
        return item;
    }, [[0, 0]], 0);

});
